<?php

namespace App\Services;

use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use XMLReader;
use ZipArchive;

final class ResumeDocument
{
    public static function serve(array $document, bool $preview): Response
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($document['path']), 404);

        $pdf = $preview && $document['format'] === 'pdf';
        if ($preview && ! $pdf) {
            return response($document['preview_text'] ?: 'A text preview is unavailable for this Word file. Download the original to view it.', 200, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Content-Security-Policy' => "sandbox; default-src 'none'; frame-ancestors 'self'",
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $encrypted = $disk->get($document['path']);
        abort_if($encrypted === null, 404);

        return response(Crypt::decryptString($encrypted), 200, [
            'Content-Type' => $pdf ? 'application/pdf' : 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition($pdf ? 'inline' : 'attachment', $document['filename'], str_replace(['%', '/', '\\'], '_', Str::ascii($document['filename']))),
            'Content-Security-Policy' => $pdf
                ? "default-src 'none'; object-src 'self'; frame-ancestors 'self'"
                : "sandbox; default-src 'none'; frame-ancestors 'none'",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function inspect(UploadedFile $file): array
    {
        $format = strtolower($file->getClientOriginalExtension());
        $name = Str::of(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME))
            ->replaceMatches('/[\p{C}\/\\\\]+/u', ' ')->squish()->limit(120, '')->toString();
        $mime = $file->getMimeType();
        $text = null;
        if ($format === 'pdf' && $mime === 'application/pdf') {
            $bytes = $file->get();
            if (! str_starts_with($bytes, '%PDF-') || ! str_contains(substr($bytes, -4096), '%%EOF')) {
                self::invalid();
            }
        } elseif ($format === 'doc' && in_array($mime, ['application/msword', 'application/x-ole-storage', 'application/CDFV2'], true)) {
            $bytes = $file->get();
            if (! str_starts_with($bytes, "\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1") || ! str_contains($bytes, mb_convert_encoding('WordDocument', 'UTF-16LE'))) {
                self::invalid();
            }
        } elseif ($format === 'docx' && in_array($mime, ['application/zip', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'], true)) {
            $text = self::wordText($file);
        } else {
            self::invalid();
        }

        return [
            'filename' => ($name ?: 'Resume').'.'.$format,
            'size' => $file->getSize(),
            'format' => $format,
            'preview_text' => $text,
            'uploaded_at' => now(),
        ];
    }

    // Read only bounded, local XML parts. Never extract archive paths, follow links or render markup.
    private static function wordText(UploadedFile $file): ?string
    {
        $zip = new ZipArchive;
        if ($zip->open($file->path(), ZipArchive::RDONLY) !== true) {
            self::invalid();
        }
        try {
            $types = $zip->getFromName('[Content_Types].xml', 262144);
            $xml = $zip->getFromName('word/document.xml', 4194305);
            if (! $types || ! str_contains($types, 'wordprocessingml.document.main+xml')
                || $zip->locateName('word/vbaProject.bin', ZipArchive::FL_NOCASE) !== false
                || ! $xml || strlen($xml) > 4194304) {
                self::invalid();
            }
        } finally {
            $zip->close();
        }

        $flags = LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING;
        $reader = XMLReader::XML($xml, null, defined('LIBXML_NO_XXE') ? $flags | LIBXML_NO_XXE : $flags);
        $text = '';
        $complete = false;
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::DOC_TYPE || ($reader->depth === 0 && $reader->nodeType === XMLReader::ELEMENT && $reader->localName !== 'document')) {
                self::invalid();
            }
            if ($reader->nodeType === XMLReader::END_ELEMENT && $reader->depth === 0) {
                $complete = true;
            }
            if (strlen($text) < 100000 && $reader->nodeType === XMLReader::ELEMENT) {
                $text .= match ($reader->localName) {
                    't' => $reader->readString(),
                    'br', 'p' => "\n",
                    'tab' => ' ',
                    default => '',
                };
            }
        }
        if (! $complete) {
            self::invalid();
        }

        return trim($text) === '' ? null : Str::limit(trim($text), 50000);
    }

    private static function invalid(): never
    {
        throw ValidationException::withMessages(['file' => 'Choose a valid PDF or Word resume. If the file is protected, export it as a PDF first.']);
    }
}
