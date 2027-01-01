<div class="overflow-x-auto" role="region" tabindex="0" aria-label="{{ $paths ? 'Opportunity types' : (isset($labels['school']) ? 'Referral channels' : 'School referrals') }}">
    <table class="recruiting-stages">
        <thead>
            <tr>
                <th scope="col">{{ $paths ? 'Opportunity' : 'Source' }}</th>
                <th scope="col">Views</th>
                <th scope="col">Saves</th>
                <th scope="col">Outbound clicks</th>
                <th scope="col">Applications</th>
                @if ($paths)<th scope="col">Share of applications</th>@endif
                <th scope="col">Hires</th>
                <th scope="col">Starts</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $key => $row)
                <tr>
                    <th scope="row" class="min-w-40 wrap-anywhere">{{ $labels[$key] }}</th>
                    <td>{{ number_format($row['views']) }}</td>
                    <td>{{ number_format($row['saves']) }}</td>
                    <td>{{ number_format($row['clicks']) }}</td>
                    <td>{{ number_format($row['applications']) }}</td>
                    @if ($paths)
                        <td>
                            <div class="recruiting-bar">
                                <span aria-hidden="true"><i style="width: {{ 100 * $row['applications'] / max(1, $report['totals']['applications']) }}%"></i></span>
                                <span>{{ \App\Services\RecruitingAnalytics::rate($row['applications'], $report['totals']['applications']) }}</span>
                            </div>
                        </td>
                    @endif
                    <td>{{ number_format($row['hires']) }}</td>
                    <td>{{ number_format($row['starts']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
