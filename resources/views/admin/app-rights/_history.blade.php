{{-- Rights change history. Needs $history --}}
<div class="card" style="margin-top:16px;">
    <h3 style="margin-top:0;">Change history</h3>
    <div style="overflow-x:auto;">
        <table class="ar-table">
            <thead><tr><th>Date / time</th><th>Changed by</th><th>Reseller</th><th>Society</th><th>Right</th><th>Old</th><th>New</th><th>IP</th></tr></thead>
            <tbody>
            @forelse ($history as $h)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($h->created_at)->format('d/m/Y H:i:s') }}</td>
                    <td>{{ $h->actor_name }} <small style="color:#999;">({{ $h->actor_role }})</small></td>
                    <td>{{ $h->reseller_username ?? '-' }}</td>
                    <td>{{ $h->society_name ?? ($h->scope === 'reseller' ? 'All (reseller maximum)' : '-') }}</td>
                    <td>{{ \App\Support\EltAppRights::FEATURES[$h->feature_key] ?? $h->feature_key }}</td>
                    <td><span class="ar-chip {{ $h->old_value ? 'ar-on' : 'ar-off' }}">{{ $h->old_value ? 'ON' : 'OFF' }}</span></td>
                    <td><span class="ar-chip {{ $h->new_value ? 'ar-on' : 'ar-off' }}">{{ $h->new_value ? 'ON' : 'OFF' }}</span></td>
                    <td>{{ $h->ip }}</td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center;color:#999;">No changes yet - every right is at its default (ON).</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
