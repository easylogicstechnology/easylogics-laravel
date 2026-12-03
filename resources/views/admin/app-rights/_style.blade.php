<style>
.ar-grid { display:grid; grid-template-columns:repeat(4, minmax(170px, 1fr)); gap:10px; }
@media (max-width: 1000px) { .ar-grid { grid-template-columns:repeat(2, minmax(150px, 1fr)); } }
.ar-item { display:flex; align-items:center; justify-content:space-between; gap:10px; border:1px solid #eee; border-radius:6px; padding:10px 12px; background:#fff; }
.ar-item.ar-master { border-color:#dc0030; background:#fff5f7; }
.ar-item.ar-locked { background:#f6f6f6; color:#999; }
.ar-item .ar-name { font-size:13px; font-weight:600; }
.ar-item small { display:block; font-size:11px; color:#999; font-weight:400; }
.ar-switch { position:relative; width:44px; height:24px; flex:0 0 44px; }
.ar-switch input { opacity:0; width:0; height:0; }
.ar-slider { position:absolute; inset:0; background:#ccc; border-radius:24px; cursor:pointer; transition:.2s; }
.ar-slider:before { content:""; position:absolute; width:18px; height:18px; left:3px; top:3px; background:#fff; border-radius:50%; transition:.2s; }
.ar-switch input:checked + .ar-slider { background:#09a275; }
.ar-switch input:checked + .ar-slider:before { transform:translateX(20px); }
.ar-switch input:disabled + .ar-slider { cursor:not-allowed; opacity:.5; }
.ar-grid.ar-all-off .ar-item:not(.ar-master) { opacity:.45; }
.ar-chip { display:inline-block; padding:2px 8px; border-radius:10px; font-size:11px; font-weight:600; }
.ar-on { background:#dcfce7; color:#16a34a; } .ar-off { background:#fee2e2; color:#dc2626; } .ar-warn { background:#fef3c7; color:#b45309; } .ar-grey { background:#f3f4f6; color:#4b5563; }
.ar-dot { display:inline-block; width:12px; height:12px; border-radius:50%; }
.ar-dot.on { background:#09a275; } .ar-dot.off { background:#dc0030; }
.ar-meta { font-size:12px; color:#777; margin-top:8px; }
.ar-table th, .ar-table td { font-size:13px; }
.ar-overview th.ar-rot { writing-mode:vertical-rl; transform:rotate(180deg); white-space:nowrap; font-size:11px; padding:6px 2px; }
.ar-overview td.c { text-align:center; padding:4px; }
</style>
