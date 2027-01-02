<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class EmployerFaq extends Model
{
    public const TEMPLATES = [
        'pay' => 'How do flat-rate pay and guaranteed hours work during a slow week?',
        'schedule' => 'How often do technicians work Saturdays or late shifts?',
        'equipment' => 'Which tools should technicians bring, and which scan tools does the shop provide?',
        'culture' => 'How does the team share work orders and help with difficult repairs?',
        'training' => 'Does the shop cover ASE exam fees or offer paid manufacturer training?',
    ];

    protected $fillable = ['topic', 'site', 'question', 'answer'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'revision' => 'integer'];
    }

    public static function sites(Employer $company): array
    {
        $sites = ['company' => 'All locations', 'main' => 'Main workplace'];
        foreach ($company->career_locations ?? [] as $site) {
            if (isset($site['id'])) {
                $sites[$site['id']] = $site['name'].' · '.$site['city'].', '.$site['state'];
            }
        }

        return $sites;
    }

    #[Scope]
    protected function forCompany(Builder $query, Employer $company): void
    {
        $query->where('employer_id', $company->id)->where('owner_id', $company->user_id);
    }

    #[Scope]
    protected function publishedFor(Builder $query, Employer $company): void
    {
        $query->forCompany($company)->whereNotNull('published_at')->whereIn('site', array_keys(self::sites($company)));
    }

    public function voter(Request $request): string
    {
        $reader = $request->user() ? 'user:'.$request->user()->id : 'guest:'.$request->session()->getId();

        return hash_hmac('sha256', 'faq:'.$this->id.':'.$reader, config('app.key'));
    }

    public static function readerVotes(Request $request, Collection $faqs): Collection
    {
        return DB::table('employer_faq_votes')
            ->whereIn('employer_faq_id', $faqs->pluck('id'))
            ->whereIn('voter', $faqs->map(fn (self $faq) => $faq->voter($request)))
            ->pluck('helpful', 'employer_faq_id');
    }
}
