<?php

namespace App\Http\Controllers\Employer;

use App\Enums\Workplace;
use App\Models\JobCampaign;
use App\Models\JobListing;
use App\Support\DemoEnvironment;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class JobCampaignController
{
    public function open(string $code, string $channel): RedirectResponse
    {
        $campaign = JobCampaign::available()->where('active', true)->where('code', $code)->with('job')->first();
        if (! $campaign) {
            return to_route('jobs.index')->with('notice', 'This hiring link is no longer available. Browse current openings.');
        }

        return redirect()->to(url()->query($campaign->job->publicUrl(), ['via' => 'campaign', 'share' => $code, 'channel' => $channel]));
    }

    private function listings(Request $request): Builder
    {
        return JobListing::publiclyAttributed()->forHiring()
            ->whereHas('employer', fn ($company) => $company->where('user_id', $request->user()->id));
    }

    public function index(Request $request): View
    {
        $filters = $request->validate(['listing' => 'nullable|integer|min:1', 'page' => 'nullable|integer|between:1,100000']);
        $listings = $this->listings($request)->with('employer:id,name')->orderBy('title')->orderBy('id')
            ->get(['id', 'employer_id', 'title', 'published_at', 'city', 'state_code']);
        $selected = isset($filters['listing']) ? $listings->find($filters['listing']) ?? abort(404) : null;
        $campaigns = JobCampaign::ownedBy($request->user())
            ->when($selected, fn ($q) => $q->where('job_listing_id', $selected->id))
            ->with('job.employer:id,name')->latest('id')->paginate(12)->withQueryString();

        return view('employer.campaigns.index', compact('campaigns', 'listings', 'selected'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['listing' => 'required|integer|min:1', 'name' => 'required|string|max:80']);
        $job = $this->listings($request)->findOrFail($data['listing']);
        $campaign = new JobCampaign;
        $campaign->owner_id = $request->user()->id;
        $campaign->employer_id = $job->employer_id;
        $campaign->job_listing_id = $job->id;
        $campaign->published_at = $job->published_at;
        $campaign->code = Str::lower(Str::random(16));
        $campaign->name = Str::squish($data['name']);
        $campaign->active = true;
        $campaign->save();

        return to_route('employer.campaigns.show', $campaign)->with('notice', 'Sharing kit created.');
    }

    public function show(Request $request, int $id): View
    {
        $campaign = JobCampaign::ownedBy($request->user())->with(['job.employer', 'job.employmentType'])->findOrFail($id);
        $available = JobCampaign::available()->whereKey($id)->exists();
        $job = $campaign->job;
        $art = null;
        if ($available && $campaign->active) {
            $location = $job->workplace === Workplace::Remote
                ? 'Remote · '.implode(', ', $job->eligible_states ?: ['US'])
                : $job->city.', '.$job->state_code.($job->workplace === Workplace::Hybrid ? ' · Hybrid' : '');
            $writer = new Writer(new GDLibRenderer(800));
            $codes = [];
            foreach (['qr', 'flyer', 'graphic'] as $channel) {
                $codes[$channel] = 'data:image/png;base64,'.base64_encode(
                    $writer->writeString($campaign->url($channel), ecLevel: ErrorCorrectionLevel::M())
                );
            }
            $art = [
                'title' => $job->title, 'company' => $job->employer->name, 'logo' => parse_url($job->employer->logoUrl() ?? '', PHP_URL_PATH) ?: null,
                'location' => $location, 'type' => $job->employmentType->name, 'pay' => $job->payLabel(),
                'background' => '/images/automotive.webp', 'brand' => '/images/logo_white.png',
                'codes' => $codes, 'urls' => collect(JobCampaign::CHANNELS)->map(fn ($label, $key) => $campaign->url($key)),
                'test' => $job->isSample() || DemoEnvironment::enabled(),
            ];
        }

        return view('employer.campaigns.show', compact('campaign', 'available', 'job', 'art') + ['metrics' => $campaign->metrics()]);
    }

    public function status(Request $request, int $id): RedirectResponse
    {
        $request->validate(['active' => 'required|boolean']);
        $active = $request->boolean('active');
        $campaign = JobCampaign::ownedBy($request->user())->when($active, fn ($q) => $q->available())->findOrFail($id);
        $campaign->active = $active;
        $campaign->save();

        return to_route('employer.campaigns.show', $campaign)->with('notice', $active ? 'Campaign resumed.' : 'Campaign paused.');
    }
}
