import { Link } from '@inertiajs/react'

/* Shared dashboard primitives. One accent (brand blue); semantic color only
   where it means status. Panels with header rows, divided KPI strips and
   compact lists instead of identical card grids. */

export function Panel({ title, sub, action, children, className = '' }) {
    return (
        <section className={`panel ${className}`}>
            {(title || action) && (
                <div className="panel-head">
                    <div className="min-w-0">
                        {title && <h3 className="panel-title">{title}</h3>}
                        {sub && <p className="panel-sub">{sub}</p>}
                    </div>
                    {action}
                </div>
            )}
            <div className="panel-body">{children}</div>
        </section>
    )
}

export function Kpi({ label, value, sub, href, tone }) {
    const tones = { good: 'text-green-700', warn: 'text-amber-700', bad: 'text-red-700' }
    const inner = (
        <>
            <p className="kpi-label">{label}</p>
            <p className={`kpi-value ${tones[tone] ?? ''}`}>{value ?? '—'}</p>
            {sub && <p className="kpi-sub" title={typeof sub === 'string' ? sub : undefined}>{sub}</p>}
        </>
    )
    return href
        ? <Link href={href} className="kpi block">{inner}</Link>
        : <div className="kpi">{inner}</div>
}

/* Pure-SVG progress ring for a single real percentage. */
export function Ring({ percent, size = 92, label, sub }) {
    const pct = percent === null || percent === undefined ? null : Math.max(0, Math.min(100, percent))
    const r = (size - 10) / 2
    const c = 2 * Math.PI * r
    const color = pct === null ? '#cbd5e1' : pct >= 90 ? '#15803d' : pct >= 75 ? '#1d4ed8' : pct >= 50 ? '#b45309' : '#b91c1c'
    return (
        <div className="flex items-center gap-4">
            <div className="relative shrink-0" style={{ width: size, height: size }}>
            <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`} role="img"
                aria-label={label ? `${label}: ${pct === null ? 'no data' : pct + '%'}` : undefined} className="shrink-0 -rotate-90">
                <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke="#e8edf2" strokeWidth="7" />
                {pct !== null && (
                    <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke={color} strokeWidth="7"
                        strokeLinecap="round" strokeDasharray={c} strokeDashoffset={c - (pct / 100) * c} />
                )}
            </svg>
            <p className="absolute inset-0 flex items-center justify-center text-xl font-semibold tnum"
                style={{ fontFamily: "'DM Sans',sans-serif" }} aria-hidden="true">
                {pct === null ? '—' : `${pct}%`}
            </p>
            </div>
            <div className="min-w-0">
                {label && <p className="text-sm font-medium text-slate-800">{label}</p>}
                {sub && <p className="text-xs text-slate-500 mt-0.5">{sub}</p>}
            </div>
        </div>
    )
}

export function ProgressBar({ percent, label }) {
    // Null percent = nothing expected yet: neutral empty bar, no
    // percentage claim (never a full green "100%").
    if (percent === null || percent === undefined) {
        return (
            <div>
                <div className="progress-track" role="progressbar"
                    aria-valuemin="0" aria-valuemax="100" aria-label={label}>
                    <div className="progress-fill bg-slate-300" style={{ width: '0%' }} />
                </div>
                {label && <p className="mt-1.5 text-xs text-slate-500 tnum">{label}</p>}
            </div>
        )
    }
    const pct = Math.max(0, Math.min(100, percent))
    return (
        <div>
            <div className="progress-track" role="progressbar"
                aria-valuenow={pct} aria-valuemin="0" aria-valuemax="100" aria-label={label}>
                <div className={`progress-fill ${pct >= 90 ? 'bg-green-600' : pct >= 50 ? 'bg-blue-700' : 'bg-amber-500'}`}
                    style={{ width: `${pct}%` }} />
            </div>
            {label && <p className="mt-1.5 text-xs text-slate-500 tnum">{label} — {pct}%</p>}
        </div>
    )
}

export function ActionCenter({ title = 'Needs attention', items }) {
    return (
        <Panel title={title} sub={items?.length ? `${items.length} open item${items.length === 1 ? '' : 's'}` : undefined}>
            {!items?.length ? (
                <p className="flex items-center gap-2 text-sm text-green-700">
                    <svg className="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" />
                    </svg>
                    Nothing needs attention right now.
                </p>
            ) : (
                <ul className="-mx-3 divide-y divide-slate-50">
                    {items.map((item, i) => (
                        <li key={i}>
                            {item.href ? (
                                <Link href={item.href} className="row-link group">
                                    <span className="flex min-w-0 gap-2.5">
                                        <span className="attention-dot" aria-hidden="true" />
                                        <span className="text-slate-700 group-hover:text-blue-800">{item.text}</span>
                                    </span>
                                    <span className="shrink-0 text-slate-300 group-hover:text-blue-700" aria-hidden="true">→</span>
                                </Link>
                            ) : (
                                <span className="row-link">
                                    <span className="flex min-w-0 gap-2.5">
                                        <span className="attention-dot" aria-hidden="true" />
                                        <span className="text-slate-700">{item.text}</span>
                                    </span>
                                </span>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    )
}

export function Deadlines({ items }) {
    return (
        <Panel title="Calendar & deadlines">
            {!items?.length ? (
                <p className="text-sm text-slate-500">No upcoming term or exam dates configured.</p>
            ) : (
                <ul className="divide-y divide-slate-50">
                    {items.map((item, i) => (
                        <li key={i} className="flex items-center justify-between gap-3 py-2.5 text-sm first:pt-0 last:pb-0">
                            <span className="min-w-0 truncate text-slate-700">{item.label}</span>
                            <span className="badge-blue shrink-0 tnum">{item.date}</span>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    )
}

export function Announcements({ items }) {
    if (!items?.length) return null
    return (
        <Panel title="Announcements">
            <div className="divide-y divide-slate-50">
                {items.map(a => (
                    <article key={a.id} className="py-3 first:pt-0 last:pb-0">
                        <p className="text-sm font-medium text-slate-800">{a.title}</p>
                        <p className="mt-0.5 text-sm leading-relaxed text-slate-600">{a.body}</p>
                        {a.published_at && <p className="mt-1 text-xs text-slate-400">{a.published_at}</p>}
                    </article>
                ))}
            </div>
        </Panel>
    )
}

export function QuickActions({ actions }) {
    if (!actions?.length) return null
    return (
        <Panel title="Quick actions">
            <div className="flex flex-wrap gap-2">
                {actions.map((action, i) => (
                    <Link key={action.href + action.label} href={action.href}
                        className={i === 0 ? 'btn-primary btn-sm' : 'btn-secondary btn-sm'}>
                        {action.label}
                    </Link>
                ))}
            </div>
        </Panel>
    )
}

function Figure({ label, value, tone }) {
    const tones = { good: 'text-green-700', warn: 'text-amber-700', bad: 'text-red-700' }
    return (
        <div className="min-w-0">
            <dt className="text-xs text-slate-500">{label}</dt>
            <dd className={`mt-0.5 truncate text-[15px] font-semibold tnum ${tones[tone] ?? 'text-slate-800'}`}>{value}</dd>
        </div>
    )
}

export function ReportProgress({ report, title = 'Report-card preparation & publication' }) {
    if (!report) return null
    const states = report.report_card_states ?? {}
    return (
        <Panel title={title}>
            <ProgressBar percent={report.percent_entered}
                label={report.expected_entries > 0
                    ? `Marks entered ${report.entered_entries}/${report.expected_entries}`
                    : 'No exam sessions yet — no marks expected'} />
            <dl className="mt-4 grid grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-4">
                <Figure label="Exam sessions" value={`${report.exam_sessions} (${report.sessions_published} published)`} />
                <Figure label="Missing marks" value={report.missing_entries} tone={report.missing_entries > 0 ? 'warn' : 'good'} />
                <Figure label="Report cards" value={report.report_cards_total} />
                <Figure label="Published" value={report.report_cards_published} tone="good" />
            </dl>
            {Object.keys(states).length > 0 && (
                <p className="mt-3 text-xs capitalize text-slate-500">
                    By state: {Object.entries(states).map(([state, count]) => `${state.replaceAll('_', ' ')} ${count}`).join(' · ')}
                </p>
            )}
            {report.preparations && (
                <p className="mt-1 text-xs text-slate-500">
                    Class-teacher preparations: draft {report.preparations.draft ?? 0} ·
                    submitted {report.preparations.submitted ?? 0} · returned {report.preparations.returned ?? 0}
                </p>
            )}
        </Panel>
    )
}

export function AttendanceToday({ attendance, title = 'Attendance today' }) {
    if (!attendance) return null
    return (
        <Panel title={title}>
            <div className="flex flex-wrap items-center gap-x-8 gap-y-4">
                <Ring percent={attendance.attendance_pct} label="Present rate"
                    sub={`${attendance.classes_marked}/${attendance.classes_total} classes marked`} />
                <dl className="grid flex-1 grid-cols-3 gap-4">
                    <Figure label="Present (incl. late)" value={attendance.present} tone="good" />
                    <Figure label="Absent" value={attendance.absent} tone={attendance.absent > 0 ? 'bad' : undefined} />
                    <Figure label="Classes marked" value={`${attendance.classes_marked}/${attendance.classes_total}`} />
                </dl>
            </div>
            {attendance.unmarked_classes?.length > 0 && (
                <p className="mt-4 border-t border-slate-50 pt-3 text-sm text-amber-800">
                    Not yet marked: {attendance.unmarked_classes.join(', ')}
                    {attendance.classes_unmarked > attendance.unmarked_classes.length ? '…' : ''}
                </p>
            )}
        </Panel>
    )
}
