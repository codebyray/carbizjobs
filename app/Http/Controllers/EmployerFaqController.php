<?php

namespace App\Http\Controllers;

use App\Actions\ContactCandidate;
use App\Enums\EmployerStatus;
use App\Models\Employer;
use App\Models\EmployerFaq;
use App\Models\EmployerQuestion;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class EmployerFaqController
{
    private function authorizeOwner(Request $request, Employer $company): void
    {
        abort_unless($company->user_id === $request->user()->id && $company->status !== EmployerStatus::Suspended, 403);
    }

    public function index(Request $request, Employer $company): View
    {
        $this->authorizeOwner($request, $company);
        $faqs = EmployerFaq::forCompany($company)->latest('updated_at')->latest('id')->get();
        $feedback = DB::table('employer_faq_votes')
            ->whereIn('employer_faq_id', $faqs->modelKeys())
            ->selectRaw('employer_faq_id, count(*) as total, sum(helpful) as positive')
            ->groupBy('employer_faq_id')->get()->keyBy('employer_faq_id');

        return view('employer.faqs.index', [
            'company' => $company, 'faqs' => $faqs, 'feedback' => $feedback,
            'sites' => EmployerFaq::sites($company), 'live' => Employer::publicCareers()->whereKey($company)->exists(),
        ]);
    }

    public function form(Request $request, Employer $company, ?int $faq = null): View
    {
        $this->authorizeOwner($request, $company);
        $entry = $faq === null ? new EmployerFaq : EmployerFaq::forCompany($company)->findOrFail($faq);
        $topic = $entry->topic ?? $request->query('topic');

        return view('employer.faqs.form', [
            'company' => $company, 'entry' => $entry, 'sites' => EmployerFaq::sites($company),
            'topic' => is_string($topic) && isset(EmployerQuestion::TOPICS[$topic]) ? $topic : '',
            'templates' => EmployerFaq::TEMPLATES,
        ]);
    }

    public function save(Request $request, Employer $company, ?int $faq = null): RedirectResponse
    {
        DB::transaction(function () use ($request, $company, $faq) {
            $company = Employer::lockForUpdate()->findOrFail($company->id);
            $this->authorizeOwner($request, $company);
            $entry = $faq === null ? new EmployerFaq : $this->current($request, $company, $faq);
            $data = $request->validate([
                'site' => ['required', 'string', Rule::in(array_keys(EmployerFaq::sites($company)))],
                'topic' => ['required', 'string', Rule::in(array_keys(EmployerQuestion::TOPICS))],
                'question' => ['required', 'string', 'max:200', ContactCandidate::NO_CONTACT_DETAILS],
                'answer' => ['required', 'string', 'max:2000', ContactCandidate::NO_CONTACT_DETAILS],
                'visibility' => ['required', Rule::in(['draft', 'published'])],
            ], [
                'site.in' => 'Choose a current workplace or all locations.',
                '*.not_regex' => 'Leave out email addresses, phone numbers and links.',
            ]);

            $entry->fill(Arr::only($data, ['site', 'topic', 'question', 'answer']));
            if ($entry->exists && $entry->isDirty()) {
                DB::table('employer_faq_votes')->where('employer_faq_id', $entry->id)->delete();
            }
            $entry->employer_id = $company->id;
            $entry->owner_id = $company->user_id;
            $entry->revision = ($entry->revision ?? 0) + 1;
            $entry->published_at = $data['visibility'] === 'published' ? ($entry->published_at ?? now()) : null;
            $entry->save();
        });

        return to_route('employer.companies.faqs.index', $company)->with('notice', 'FAQ saved.');
    }

    public function destroy(Request $request, Employer $company, int $faq): RedirectResponse
    {
        DB::transaction(function () use ($request, $company, $faq) {
            $company = Employer::lockForUpdate()->findOrFail($company->id);
            $this->authorizeOwner($request, $company);
            $this->current($request, $company, $faq)->delete();
        });

        return to_route('employer.companies.faqs.index', $company)->with('notice', 'FAQ deleted.');
    }

    private function current(Request $request, Employer $company, int $faq): EmployerFaq
    {
        $entry = EmployerFaq::forCompany($company)->lockForUpdate()->findOrFail($faq);
        if ($request->integer('revision') !== $entry->revision) {
            throw ValidationException::withMessages(['revision' => 'This FAQ changed. Reload the page before making changes.']);
        }

        return $entry;
    }

    public function feedback(Request $request, string $slug, int $faq): JsonResponse|RedirectResponse
    {
        $request->validate(['helpful' => ['required', 'boolean'], 'revision' => ['required', 'integer']]);
        $helpful = $request->boolean('helpful');
        $company = DB::transaction(function () use ($request, $slug, $faq, $helpful) {
            $company = Employer::publicCareers()->where('profile_slug', $slug)->lockForUpdate()->firstOrFail();
            abort_if($company->user_id === $request->user()?->id, 403);
            $entry = EmployerFaq::publishedFor($company)->lockForUpdate()->findOrFail($faq);
            abort_unless($entry->revision === $request->integer('revision'), 409);

            DB::table('employer_faq_votes')->upsert([
                'employer_faq_id' => $faq, 'voter' => $entry->voter($request), 'helpful' => $helpful,
                'created_at' => now(), 'updated_at' => now(),
            ], ['employer_faq_id', 'voter'], ['helpful', 'updated_at']);

            return $company;
        });
        $message = 'Thanks for your feedback.';

        return $request->expectsJson() ? response()->json(compact('helpful', 'message'))
            : redirect($company->publicUrl().'#faqs')->with('notice', $message);
    }
}
