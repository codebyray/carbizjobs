<?php

namespace App\Console\Commands;

use App\Actions\HandleSubscriptionEvent;
use App\Services\StripeCheckout;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class ListenForPromotions extends Command
{
    protected $signature = 'promotions:listen';

    protected $description = 'Forward Stripe test checkout, subscription and refund events to the local employer portal';

    public function handle(): int
    {
        $endpoint = route('stripe.webhook');
        $host = parse_url($endpoint, PHP_URL_HOST);
        if (! app()->environment('local') || ! str_starts_with((string) config('promotions.stripe_secret'), 'sk_test_')
            || (! str_ends_with($host, '.test') && ! in_array($host, ['localhost', '127.0.0.1'], true))) {
            $this->error('Use a local .test or localhost portal with a Stripe test key.');

            return self::FAILURE;
        }

        $env = ['STRIPE_API_KEY' => config('promotions.stripe_secret')];
        $check = new Process(['stripe', 'listen', '--print-secret'], env: $env, timeout: 20);
        if ($check->run() !== 0 || ! StripeCheckout::enabled() || trim($check->getOutput()) !== config('promotions.webhook_secret')) {
            $this->error('Check your Stripe CLI and set STRIPE_CLI_WEBHOOK_SECRET to the signing secret for this test account.');

            return self::FAILURE;
        }

        $listener = new Process([
            'stripe', 'listen', '--forward-to', $endpoint, '--events',
            'checkout.session.completed,checkout.session.async_payment_succeeded,checkout.session.async_payment_failed,checkout.session.expired,charge.refunded,'.implode(',', HandleSubscriptionEvent::EVENTS),
        ], env: $env, timeout: null);

        $this->info('Forwarding Stripe test events to '.$endpoint);
        $listener->start();
        $this->trap([SIGINT, SIGTERM], fn () => $listener->stop());
        $listener->wait(function ($type, $output) {
            // The CLI startup message contains the signing secret.
            if (str_contains($output, 'Ready!')) {
                $this->info('Stripe test listener ready.');
            }
            if (preg_match('/\[(\d{3})\] POST/', $output, $matches)) {
                $this->line('Webhook response '.$matches[1]);
            }
        });

        if (! $listener->isSuccessful() && ! $listener->hasBeenSignaled()) {
            $this->error('Stripe listener stopped. Check your connection and test key.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
