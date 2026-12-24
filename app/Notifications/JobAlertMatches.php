<?php

namespace App\Notifications;

use App\Models\JobAlert;
use App\Support\JobSearch;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

final class JobAlertMatches extends Notification
{
    public function __construct(public JobAlert $alert, public array $matches, public string $summary, public bool $test = false) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $following = $this->alert->employer_id !== null;

        $subject = $following ? 'New jobs at '.$this->matches[0]['company'] : 'New matches for '.$this->alert->name;

        return (new MailMessage)
            ->subject($this->test ? 'Test job alert · '.$this->alert->name : $subject)
            ->markdown('mail.job-alert', [
                'alert' => $this->alert,
                'test' => $this->test,
                'matches' => $this->matches,
                'summary' => $this->summary,
                'following' => $following,
                'searchUrl' => $following ? $this->alert->employer->publicUrl() : JobSearch::url($this->alert->filters),
                'unsubscribeUrl' => URL::temporarySignedRoute('alerts.unsubscribe', now()->addDays(90), ['alert' => $this->alert->id]),
            ]);
    }
}
