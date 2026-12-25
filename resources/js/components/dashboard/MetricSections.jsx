import { Link } from '@inertiajs/react'

export function ProgressBar({ percent, label }) {
    const pct = Math.max(0, Math.min(100, percent ?? 0))
    return (
        <div>
            <div className="w-full bg-slate-100 rounded-full h-2.5 overflow-hidden" role="progressbar"
                aria-valuenow={pct} aria-valuemin="0" aria-valuemax="100" aria-label={label}>
                <div className={`h-full rounded-full ${pct >= 90 ? 'bg-green-600' : pct >= 50 ? 'bg-blue-700' : 'bg-amber-500'}`}
                    style={{ width: `${pct}%` }} />
            </div>
            {label && <p className="mt-1 text-xs text-slate-500">{label} — {pct}%</p>}
        </div>
    )
}

export function ActionCenter({ title = 'Action center', items }) {
    return (
        <section className="card p-5">
            <h3 className="font-semibold text-slate-800 mb-3">{title}</h3>
            {!items?.length ? (
                <p className="text-sm text-green-700">Nothing needs attention right now.</p>
            ) : (
                <ul className="space-y-2">
                    {items.map((item, i) => (
                        <li key={i} className="text-sm flex gap-2">
                            <span className="text-amber-600 shrink-0">●</span>
                            {item.href
                                ? <Link href={item.href} className="text-slate-700 hover:text-blue-700 hover:underline">{item.text}</Link>
                                : <span className="text-slate-700">{item.text}</span>}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    )
}

export function Deadlines({ items }) {
    return (
        <section className="card p-5">
            <h3 className="font-semibold text-slate-800 mb-3">Calendar &amp; deadlines</h3>
            {!items?.length ? (
                <p className="text-sm text-slate-500">No upcoming term or exam dates configured.</p>
            ) : (
                <ul className="space-y-2">
                    {items.map((item, i) => (
                        <li key={i} className="flex items-center justify-between gap-3 text-sm">
                            <span className="text-slate-700">{item.label}</span>
                            <span className="badge-blue text-xs shrink-0">{item.date}</span>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    )
}

export function Announcements({ items }) {
    if (!items?.length) return null
    return (
        <section className="card p-5">
            <h3 className="font-semibold text-slate-800 mb-3">Announcements</h3>
            <div className="space-y-3">
                {items.map(a => (
                    <article key={a.id} className="border-b border-slate-100 pb-3 last:border-0 last:pb-0">
                        <p className="text-sm font-medium text-slate-800">{a.title}</p>
                        <p className="text-sm text-slate-600 mt-0.5">{a.body}</p>
                        {a.published_at && <p className="text-xs text-slate-400 mt-1">{a.published_at}</p>}
                    </article>
                ))}
            </div>
        </section>
    )
}

export function QuickActions({ actions }) {
    if (!actions?.length) return null
    return (
        <section className="card p-5">
            <h3 className="font-semibold text-slate-800 mb-3">Quick actions</h3>
            <div className="flex flex-wrap gap-3">
                {actions.map(action => (
                    <Link key={action.href + action.label} href={action.href} className="btn-secondary text-sm">
                        {action.label}
                    </Link>
                ))}
            </div>
        </section>
    )
}

export function ReportProgress({ report, title = 'Report-card preparation & publication' }) {
    if (!report) return null
    const states = report.report_card_states ?? {}
    return (
        <section className="card p-5">
            <h3 className="font-semibold text-slate-800 mb-3">{title}</h3>
            <ProgressBar percent={report.percent_entered}
                label={`Marks entered ${report.entered_entries}/${report.expected_entries}`} />
            <dl className="mt-3 grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm">
                <div><dt className="text-slate-500 text-xs">Exam sessions</dt><dd className="font-semibold">{report.exam_sessions} ({report.sessions_published} published)</dd></div>
                <div><dt className="text-slate-500 text-xs">Missing marks</dt><dd className="font-semibold">{report.missing_entries}</dd></div>
                <div><dt className="text-slate-500 text-xs">Report cards</dt><dd className="font-semibold">{report.report_cards_total}</dd></div>
                <div><dt className="text-slate-500 text-xs">Published</dt><dd className="font-semibold">{report.report_cards_published}</dd></div>
            </dl>
            {Object.keys(states).length > 0 && (
                <p className="mt-3 text-xs text-slate-500">
                    By state: {Object.entries(states).map(([state, count]) => `${state} ${count}`).join(' · ')}
                </p>
            )}
            {report.preparations && (
                <p className="mt-1 text-xs text-slate-500">
                    Class-teacher preparations: draft {report.preparations.draft ?? 0} ·
                    submitted {report.preparations.submitted ?? 0} · returned {report.preparations.returned ?? 0}
                </p>
            )}
        </section>
    )
}

export function AttendanceToday({ attendance, title = 'Attendance today' }) {
    if (!attendance) return null
    return (
        <section className="card p-5">
            <h3 className="font-semibold text-slate-800 mb-3">{title}</h3>
            <dl className="grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm">
                <div><dt className="text-slate-500 text-xs">Present (incl. late)</dt><dd className="font-semibold">{attendance.present}</dd></div>
                <div><dt className="text-slate-500 text-xs">Absent</dt><dd className="font-semibold">{attendance.absent}</dd></div>
                <div><dt className="text-slate-500 text-xs">Attendance %</dt><dd className="font-semibold">{attendance.attendance_pct !== null ? `${attendance.attendance_pct}%` : '—'}</dd></div>
                <div><dt className="text-slate-500 text-xs">Classes marked</dt><dd className="font-semibold">{attendance.classes_marked}/{attendance.classes_total}</dd></div>
            </dl>
            {attendance.unmarked_classes?.length > 0 && (
                <p className="mt-3 text-sm text-amber-700">
                    Not yet marked: {attendance.unmarked_classes.join(', ')}
                    {attendance.classes_unmarked > attendance.unmarked_classes.length ? '…' : ''}
                </p>
            )}
        </section>
    )
}
