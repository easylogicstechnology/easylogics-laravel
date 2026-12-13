@extends('layouts.app')

@section('title', 'App Download & Invite - EasyLogics')

@section('content')
<div class="e3">
<div>
    <h2 class="e3-title">App Download &amp; Invite</h2>
    <div class="e3-sub">{{ $societyName }} &middot; share the ELT Society app with members by QR code, e-mail or WhatsApp</div>
</div>

@include('partials.app-qr-card', ['aqCompact' => true, 'aqHeading' => 'h3', 'aqShare' => true])

<section class="e3-tiles" aria-label="Summary">
    <div class="e3-tile t-navy">
        <div class="e3-top"><div><div class="e3-val">{{ $total }}</div><div class="e3-lbl">Active members</div></div><span class="e3-ico"><i class="fa fa-users"></i></span></div>
    </div>
    <div class="e3-tile t-sky">
        <div class="e3-top"><div><div class="e3-val">{{ $withEmail }}</div><div class="e3-lbl">With an e-mail</div></div><span class="e3-ico"><i class="fa fa-envelope"></i></span></div>
    </div>
    <div class="e3-tile t-orange">
        <div class="e3-top"><div><div class="e3-val" id="aiSentTile">{{ $sentCount }}</div><div class="e3-lbl">Link already e-mailed</div></div><span class="e3-ico"><i class="fa fa-paper-plane"></i></span></div>
    </div>
</section>

<section class="e3-card">
    <h3><span class="e3-hi"><i class="fa fa-envelope-o"></i></span>E-mail the app link to members</h3>
    <p style="margin:0 0 14px;color:#4A5B7A;font-size:14px;line-height:1.55">
        Each member gets one e-mail with the <b>Download</b> button, the QR code and the 3 install steps. Members without an e-mail are not selected &mdash;
        share the link with them on WhatsApp. E-mails go in small batches of {{ $batch }}.
    </p>
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:14px">
        <a class="e3-btn" href="{{ route('society.memberApp.appInvite.preview') }}" target="_blank" rel="noopener"><i class="fa fa-eye"></i> Preview e-mail</a>
        <button type="button" class="e3-btn orange" id="aiSendBtn" onclick="aiSend()"><i class="fa fa-paper-plane"></i> Send to selected (<span id="aiSelCount">0</span>)</button>
        <label style="font-size:13px;color:#4A5B7A;display:inline-flex;align-items:center;gap:6px"><input type="checkbox" id="aiOnlyNew" checked onchange="aiSelectDefault()"> Select only members not sent yet</label>
        <input type="search" class="e3-input" id="aiSearch" placeholder="Search flat, name or e-mail" oninput="aiFilter()" style="margin-left:auto;min-width:230px">
    </div>
    <div id="aiProgress" style="display:none;margin-bottom:12px">
        <div style="height:12px;border-radius:99px;background:#E3E9F3;overflow:hidden;box-shadow:inset 0 2px 0 rgba(0,0,0,.06)"><div id="aiBar" style="height:100%;width:0;background:linear-gradient(90deg,#FFC61E,#F7941D);transition:width .3s"></div></div>
        <div id="aiProgressText" style="font-size:13px;color:#4A5B7A;margin-top:6px"></div>
    </div>
    <div style="overflow-x:auto;max-height:560px;overflow-y:auto">
    <table id="aiTable">
        <thead><tr>
            <th style="width:34px"><input type="checkbox" id="aiAll" onchange="aiToggleAll(this.checked)" title="Select all shown"></th>
            <th>Flat</th><th>Member</th><th>E-mail</th><th>Last e-mailed</th><th>Status</th>
        </tr></thead>
        <tbody>
        @forelse($rows as $r)
            <tr data-id="{{ $r['id'] }}" data-sent="{{ $r['sent'] ? 1 : 0 }}" data-has="{{ $r['emails'] ? 1 : 0 }}" data-q="{{ strtolower($r['flat'] . ' ' . $r['name'] . ' ' . implode(' ', $r['emails'])) }}">
                <td>@if($r['emails'])<input type="checkbox" class="ai-cb" value="{{ $r['id'] }}" onchange="aiCount()">@endif</td>
                <td><b>{{ $r['flat'] }}</b></td>
                <td>{{ $r['name'] }}</td>
                <td style="word-break:break-all">{!! $r['emails'] ? e(implode(', ', $r['emails'])) : '<span style="color:#9AA8BD">no e-mail</span>' !!}</td>
                <td class="ai-when">{{ $r['sent'] ?? '-' }}</td>
                <td class="ai-st">@if(!$r['emails'])<span class="e3-pill off">No e-mail</span>@elseif($r['sent'])<span class="e3-pill on">Sent</span>@else<span style="color:#9AA8BD">Not sent</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="6" style="text-align:center;color:#4A5B7A;padding:20px">No active members found.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</section>
</div>

<script>
(function () {
    const BATCH = {{ (int) $batch }};
    const SEND_URL = @json(route('society.memberApp.appInvite.send'));
    const CSRF = @json(csrf_token());
    const rows = () => Array.from(document.querySelectorAll('#aiTable tbody tr[data-id]'));
    const boxes = () => Array.from(document.querySelectorAll('.ai-cb'));
    let busy = false;

    window.aiCount = function () {
        document.getElementById('aiSelCount').textContent = boxes().filter(b => b.checked).length;
    };
    window.aiSelectDefault = function () {
        const onlyNew = document.getElementById('aiOnlyNew').checked;
        boxes().forEach(b => { const tr = b.closest('tr'); b.checked = tr.style.display !== 'none' && (!onlyNew || tr.dataset.sent !== '1'); });
        aiCount();
    };
    window.aiToggleAll = function (on) {
        boxes().forEach(b => { if (b.closest('tr').style.display !== 'none') b.checked = on; });
        aiCount();
    };
    window.aiFilter = function () {
        const q = document.getElementById('aiSearch').value.trim().toLowerCase();
        rows().forEach(tr => { tr.style.display = !q || tr.dataset.q.includes(q) ? '' : 'none'; });
    };
    function status(id, cls, text, when) {
        const tr = document.querySelector('#aiTable tr[data-id="' + id + '"]');
        if (!tr) return;
        const span = document.createElement('span');
        span.className = 'e3-pill ' + cls;
        span.textContent = text;
        const st = tr.querySelector('.ai-st');
        st.textContent = '';
        st.appendChild(span);
        if (when) { tr.querySelector('.ai-when').textContent = when; tr.dataset.sent = '1'; }
    }
    window.aiSend = async function () {
        if (busy) return;
        const ids = boxes().filter(b => b.checked).map(b => parseInt(b.value, 10));
        if (!ids.length) { alert('Please select at least one member with an e-mail.'); return; }
        if (!confirm('Send the ELT Society app download link by e-mail to ' + ids.length + ' member(s)?')) return;
        busy = true;
        const btn = document.getElementById('aiSendBtn');
        btn.disabled = true; btn.style.opacity = .6;
        const prog = document.getElementById('aiProgress'), bar = document.getElementById('aiBar'), txt = document.getElementById('aiProgressText');
        prog.style.display = '';
        let done = 0, sent = 0, failed = 0, skipped = 0, stopped = false;
        for (let i = 0; i < ids.length && !stopped; i += BATCH) {
            const part = ids.slice(i, i + BATCH);
            part.forEach(id => status(id, '', 'Sending...'));
            txt.textContent = 'Sending ' + (i + 1) + '-' + Math.min(i + BATCH, ids.length) + ' of ' + ids.length + '...';
            try {
                const res = await fetch(SEND_URL, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF }, body: JSON.stringify({ member_ids: part }) });
                const j = await res.json().catch(() => ({}));
                if (!res.ok || !j.results) throw new Error(j.message || ('Server error ' + res.status));
                j.results.forEach(r => {
                    if (r.status === 'stop') { stopped = true; txt.textContent = r.message; return; }
                    if (r.status === 'sent') { sent++; status(r.id, 'on', 'Sent', r.at); }
                    else if (r.status === 'failed') { failed++; status(r.id, 'off', r.message); }
                    else { skipped++; status(r.id, 'off', r.message); }
                });
            } catch (e) {
                failed += part.length;
                part.forEach(id => status(id, 'off', 'Not sent: ' + e.message));
                stopped = true;
                txt.textContent = 'Stopped: ' + e.message;
            }
            done = Math.min(i + BATCH, ids.length);
            bar.style.width = Math.round(done * 100 / ids.length) + '%';
        }
        document.getElementById('aiSentTile').textContent = rows().filter(tr => tr.dataset.sent === '1' && tr.dataset.has === '1').length;
        if (!stopped) txt.textContent = 'Done: ' + sent + ' sent, ' + skipped + ' skipped, ' + failed + ' failed.';
        else txt.textContent += ' (' + sent + ' sent before stopping)';
        busy = false; btn.disabled = false; btn.style.opacity = 1;
        aiSelectDefault();
    };
    aiSelectDefault();
})();
</script>
@endsection
