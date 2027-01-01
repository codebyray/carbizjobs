<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class JobCsv
{
    public const LIMIT = 100;

    public const REQUIRED = ['title', 'category', 'employment_type', 'workplace', 'link_type'];

    public const OPTIONAL = [
        'zip_code', 'apply_url', 'summary', 'description', 'benefits', 'eligible_states',
        'pay_basis', 'minimum', 'maximum', 'pay_notes', 'is_confidential', 'application_questions',
        ...AutomotiveDetails::FIELDS,
    ];

    public static function sample(): StreamedResponse
    {
        return self::download('job-listings.csv', [
            [...self::REQUIRED, ...self::OPTIONAL],
            ['Automotive Technician', 'Automotive Technician', 'Full Time', 'onsite', 'apply', '92555',
                'https://example.com/jobs/technician', 'Inspect and repair vehicles in our service department.',
                'Diagnose concerns, complete repairs and document results.', 'Paid training', '', 'flat_rate', '25', '38.50', '', 'no', '',
                'A5|A6', '', 'Ford|Lincoln', 'Brakes|Diagnostics', 'L1', '',
                'Wiring diagrams', 'Welding', 'Brake repair', 'EV service', 'Scan tools', 'Alignment rack', '2', '35', 'day', 'rotating',
                '600', '250', '2000', 'yes', 'yes', 'no', 'yes', '', '', ''],
            ['BDC Representative', 'Business Development', 'Part Time', 'remote', 'quick_apply', '', '',
                'Schedule customer appointments and follow up on inquiries.', '', '', 'CA|AZ', 'hourly', '22', '26', '', 'no',
                'Which shifts are you available to work?', ...array_fill(0, count(AutomotiveDetails::FIELDS), '')],
        ]);
    }

    public static function download(string $filename, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'wb');
            foreach ($rows as $row) {
                fputcsv($out, $row, ',', '"', '', "\r\n");
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public static function read(UploadedFile $file): array
    {
        $text = $file->get();
        if (! mb_check_encoding($text, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $text)) {
            self::fail('Save your spreadsheet as a UTF-8 CSV file.');
        }

        $text = str_replace(["\r\n", "\r"], "\n", preg_replace('/^\xEF\xBB\xBF/', '', $text));
        // Bound allocation before fgetcsv expands an entire row into individual cells.
        if (substr_count($text, ',') > 100000 || substr_count($text, "\n") > 50000) {
            self::fail('This file has too many separators or lines. Split it into smaller CSV files.');
        }
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $text);
        rewind($stream);

        try {
            $header = fgetcsv($stream, escape: '');
            if (! $header) {
                self::fail('The CSV file is empty.');
            }
            $header = array_map(fn ($key) => strtolower(trim((string) $key)), $header);
            if (count($header) !== count(array_unique($header)) || array_diff($header, [...self::REQUIRED, ...self::OPTIONAL])) {
                self::fail('Unknown or repeated column. Use the column names in the sample CSV.');
            }
            if ($missing = array_diff(self::REQUIRED, $header)) {
                self::fail('Missing required columns — '.implode(', ', $missing).'.');
            }

            $rows = [];
            $number = 1;
            while (! feof($stream)) {
                $start = ftell($stream);
                $values = fgetcsv($stream, escape: '');
                $number++;
                if ($values === false || $values === [null]) {
                    continue;
                }
                if (count($rows) >= self::LIMIT) {
                    self::fail('Upload up to '.self::LIMIT.' jobs per CSV. Split larger files into smaller batches.');
                }
                // PHP accepts unfinished quoted cells and may swallow subsequent records.
                if (substr_count($text, '"', $start, ftell($stream) - $start) % 2) {
                    self::fail("Check the quotation marks in row $number and upload the file again.");
                }
                $rows[$number] = count($header) === count($values)
                    ? array_combine($header, array_map(fn ($value) => trim((string) $value) === '' ? null : trim($value), $values))
                    : null;
            }
            if (! $rows) {
                self::fail('Include at least one job below the header row.');
            }

            return $rows;
        } finally {
            fclose($stream);
        }
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['csv' => $message]);
    }
}
