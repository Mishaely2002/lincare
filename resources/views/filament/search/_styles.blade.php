<style>
    .lc-se-grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); }
    .lc-se-stat { border: 1px solid rgba(15, 23, 42, .08); border-radius: .85rem; padding: 1rem 1.1rem; background: #fff; }
    .lc-se-stat__label { font-size: .78rem; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: .03em; }
    .lc-se-stat__value { margin-top: .3rem; font-size: 1.55rem; font-weight: 800; color: #0B1437; line-height: 1.15; }
    .lc-se-stat__hint { margin-top: .2rem; font-size: .8rem; color: #64748b; }
    .lc-se-ok { color: #0E9F6E; } .lc-se-bad { color: #E80909; } .lc-se-warn { color: #B45309; }
    .lc-se-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .lc-se-table th { text-align: left; font-size: .75rem; text-transform: uppercase; letter-spacing: .03em; color: #64748b; padding: .45rem .6rem; border-bottom: 1px solid #e5e7eb; }
    .lc-se-table td { padding: .5rem .6rem; border-bottom: 1px solid #f1f5f9; vertical-align: top; }
    .lc-se-table td.num, .lc-se-table th.num { text-align: right; white-space: nowrap; }
    .lc-se-table mark { background: #E6EAFF; color: inherit; border-radius: 3px; padding: 0 1px; }
    .lc-se-cols { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); }
    .lc-se-chips { display: flex; flex-wrap: wrap; gap: .4rem; }
    .lc-se-chip { display: inline-block; padding: .15rem .55rem; border-radius: 999px; background: #EEF1FF; color: #0500FE; font-size: .78rem; font-weight: 600; font-family: ui-monospace, monospace; }
    .lc-se-muted { color: #64748b; font-size: .85rem; }
    .lc-se-input { width: 100%; border: 1px solid #cbd5e1; border-radius: .6rem; padding: .65rem .85rem; font-size: 1rem; }
    .lc-se-input:focus { outline: 2px solid #0500FE; outline-offset: 1px; }
    .lc-se-err { color: #B91C1C; font-size: .8rem; }
    .lc-se-period { display: inline-flex; gap: .25rem; padding: .2rem; border-radius: .6rem; background: #F1F5F9; }
    .lc-se-period button { padding: .3rem .75rem; border-radius: .45rem; font-size: .82rem; font-weight: 600; color: #334155; }
    .lc-se-period button.is-on { background: #fff; color: #0500FE; box-shadow: 0 1px 2px rgba(0,0,0,.08); }
</style>
