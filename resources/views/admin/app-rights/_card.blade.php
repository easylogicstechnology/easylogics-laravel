{{-- ELT APP RIGHTS card. Needs: $features, $values (key => bool), $action, optional $locked (key => true), $hidden (name => value), $title, $note --}}
@php $locked = $locked ?? []; $hidden = $hidden ?? []; @endphp
<form method="POST" action="{{ $action }}" class="ar-form" onsubmit="return arConfirm(this)">
    @csrf
    @foreach ($hidden as $hn => $hv)
        <input type="hidden" name="{{ $hn }}" value="{{ $hv }}">
    @endforeach
    <div class="ar-grid {{ empty($values['mobile_app']) ? 'ar-all-off' : '' }}">
        @foreach ($features as $key => $label)
            @php $isLocked = !empty($locked[$key]); $on = !empty($values[$key]) && !$isLocked; @endphp
            <label class="ar-item {{ $key === 'mobile_app' ? 'ar-master' : '' }} {{ $isLocked ? 'ar-locked' : '' }}" title="{{ $isLocked ? 'Not allowed for this reseller' : '' }}">
                <span class="ar-name">{{ $label }}
                    @if ($isLocked)<small>Not allowed for this reseller</small>@elseif ($key === 'mobile_app')<small>Main switch: OFF = whole app off</small>@endif
                </span>
                <span class="ar-switch">
                    @unless ($isLocked)
                        <input type="hidden" name="rights[{{ $key }}]" value="0">
                    @endunless
                    <input type="checkbox" name="rights[{{ $key }}]" value="1" data-key="{{ $key }}" data-was="{{ $on ? 1 : 0 }}"
                        {{ $on ? 'checked' : '' }} {{ $isLocked ? 'disabled' : '' }}
                        @if ($key === 'mobile_app') onchange="this.closest('.ar-grid').classList.toggle('ar-all-off', !this.checked)" @endif>
                    <span class="ar-slider"></span>
                </span>
            </label>
        @endforeach
    </div>
    <div style="margin-top:14px; display:flex; align-items:center; gap:14px; flex-wrap:wrap;">
        <button type="submit" class="btn btn-primary">Save Rights</button>
        @if (!empty($note))<span class="ar-meta" style="margin:0;">{{ $note }}</span>@endif
    </div>
</form>
@once
<script>
function arConfirm(form) {
    var names = { mobile_app: 'all app users', member_login: 'all members', guard_app: 'all security guards', society_dashboard: 'the society admin app logins' };
    var who = [];
    form.querySelectorAll('input[type=checkbox][data-key]').forEach(function (cb) {
        if (cb.dataset.was === '1' && !cb.checked && names[cb.dataset.key]) { who.push(names[cb.dataset.key]); }
    });
    if (!who.length) { return true; }
    return confirm('Switching this OFF will log out ' + who.join(', ') + ' of ' + (form.dataset.scope || 'these societies') + ' right away. Continue?');
}
</script>
@endonce
