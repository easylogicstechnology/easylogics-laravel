{{-- Reseller / society filter row. Needs $resellers, $societyList, $filters; extra inputs go in $slot-like $extra (HTML string) --}}
<select name="reseller" class="form-control" style="max-width:280px;" onchange="this.form.society && (this.form.society.value=''); this.form.submit()">
    <option value="">All resellers</option>
    @foreach ($resellers as $r)
        <option value="{{ $r->id }}" {{ (string) $filters['reseller'] === (string) $r->id ? 'selected' : '' }}>{{ $r->name }} ({{ $r->username }})</option>
    @endforeach
</select>
@if ($societyList->count())
    <select name="society" class="form-control" style="max-width:300px;" onchange="this.form.submit()">
        <option value="">All its societies</option>
        @foreach ($societyList as $sid => $sname)
            <option value="{{ $sid }}" {{ (int) $filters['society'] === (int) $sid ? 'selected' : '' }}>{{ $sname }}</option>
        @endforeach
    </select>
@elseif ($filters['society'])
    <input type="hidden" name="society" value="{{ $filters['society'] }}">
@endif
