<?php

namespace App\Http\Controllers;

use App\Services\Newsletter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class NewsletterController
{
    public function __invoke(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validateWithBag('newsletter', [
            'newsletter_email' => ['required', 'string', 'max:255', 'email'],
        ], [], ['newsletter_email' => 'email address']);

        try {
            Newsletter::subscribe($data['newsletter_email']);
        } catch (RuntimeException $e) {
            logger()->warning($e->getMessage());
            $message = 'Newsletter signup is unavailable right now. Please try again later.';

            return $request->expectsJson()
                ? response()->json(compact('message'), 503)
                : back()->with('newsletter_error', $message);
        }

        $message = 'Thanks! We received your newsletter request. If you get a confirmation email, follow the link to finish.';

        return $request->expectsJson()
            ? response()->json(compact('message'))
            : back()->with('notice', $message);
    }
}
