import { Head, Link } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { formatNaira } from '../../hooks/useCurrency'
import { ActionCenter, Announcements, AttendanceToday, Deadlines, QuickActions, ReportProgress } from '../../components/dashboard/MetricSections'
import GuidanceCard from '../../components/dashboard/GuidanceCard'

function StatCard({ label, value, sub, color = 'blue', href }) {
    const colors = {
        blue:   'bg-blue-50 text-blue-700 border-blue-100',
        green:  'bg-green-50 text-green-700 border-green-100',
        amber:  'bg-amber-50 text-amber-700 border-amber-100',
        red:    'bg-red-50 text-red-700 border-red-100',
        purple: 'bg-purple-50 text-purple-700 border-purple-100',
        slate:  'bg-slate-50 text-slate-700 border-slate-100',
    }
    const inner = (
        <div className={`card p-5 border ${colors[color]} ${href ? 'hover:shadow-md transition-shadow' : ''}`}>
            <p className="text-xs font-semibold uppercase tracking-wide opacity-70 mb-1">{label}</p>
            <p className="text-3xl font-bold leading-none mb-1">{value ?? '—'}</p>
            {sub && <p className="text-xs opacity-60 mt-1">{sub}</p>}
        </div>
    )
    return href ? <Link href={href}>{inner}</Link> : inner
}

function TrendBar({ day }) {
    const total = (day.present ?? 0) + (day.absent ?? 0)
    const pct   = total > 0 ? Math.round((day.present / total) * 100) : 0
    const color = pct >= 90 ? 'bg-green-500' : pct >= 75 ? 'bg-amber-500' : 'bg-red-500'
    return (
        <div className="flex flex-col items-center gap-1 flex-1">
            <div className="w-full bg-slate-100 rounded-full overflow-hidden" style={{ height: 40 }}>
                <div className={`${color} w-full rounded-full`} style={{ height: `${pct}%`, marginTop: `${100 - pct}%` }} />
            </div>
            <span className="text-xs text-slate-400 font-mono">
                {new Date(day.date).toLocaleDateString('en-NG', { weekday: 'short' })}
            </span>
            <span className="text-xs font-semibold text-slate-600">{pct}%</span>
        </div>
    )
}

// Full literal class names, not concatenated at runtime: Tailwind only
// generates CSS for class strings it can find literally in source, and
// `badge-amber` does not exist in app.css (only green/red/blue/gray do) —
// a `badge-${color}` template would have silently rendered unstyled.
const HEALTH_BADGE_CLASS = { healthy: 'badge-green', warning: 'badge-gray', critical: 'badge-red' }


function LifecycleCard({ lifecycle }) {
    const { session, term, phase, phases, signals, next_action } = lifecycle
    const currentIndex = phases.findIndex((p) => p.key === phase)

    const attention = []
    if (signals.classes_unmarked_today > 0) {
        attention.push({
            href: '/admin/attendance',
            text: `${signals.classes_unmarked_today} class(es) have not marked attendance today` +
                (signals.classes_unmarked_names.length ? `: ${signals.classes_unmarked_names.join(', ')}${signals.classes_unmarked_today > signals.classes_unmarked_names.length ? '…' : ''}` : ''),
        })
    }
    signals.results_missing_by_class.forEach((m) => {
        attention.push({ href: m.href, text: `${m.class}: ${m.missing} result(s) still missing this term` })
    })
    if (signals.unpaid_invoices > 0) {
        attention.push({ href: '/admin/fees/invoices', text: `${signals.unpaid_invoices} unpaid invoice(s) this term` })
    }
    if (signals.pending_admissions > 0) {
        attention.push({ href: '/admin/admissions', text: `${signals.pending_admissions} admission application(s) awaiting review` })
    }

    return (
        <div className="card p-5">
            <div className="flex flex-wrap items-center justify-between gap-2 mb-4">
                <h3 className="font-semibold text-slate-800">
                    Term progress{session && term ? ` — ${session.name} · ${term.name}` : ''}
                </h3>
                <span className="badge-blue">{lifecycle.phase_label}</span>
            </div>

            <ol className="flex flex-wrap items-center gap-y-2 mb-4" aria-label="Term lifecycle">
                {phases.map((p, i) => (
                    <li key={p.key} className="flex items-center">
                        <span className={`px-2.5 py-1 rounded-full text-xs font-medium whitespace-nowrap
                            ${i < currentIndex ? 'bg-green-100 text-green-700'
                                : i === currentIndex ? 'bg-blue-700 text-white'
                                : 'bg-slate-100 text-slate-500'}`}>
                            {i < currentIndex ? '✓ ' : ''}{p.label}
                        </span>
                        {i < phases.length - 1 && <span className="mx-1 text-slate-300">→</span>}
                    </li>
                ))}
            </ol>

            {signals.results_expected > 0 && (
                <p className="text-sm text-slate-600 mb-3">
                    Results entered: <strong>{signals.results_entered} / {signals.results_expected}</strong>
                    {' '}({Math.round((signals.results_entered / signals.results_expected) * 100)}%)
                    {signals.report_cards_published > 0 && <> · {signals.report_cards_published} report card(s) published</>}
                </p>
            )}

            {attention.length > 0 && (
                <ul className="space-y-1.5 mb-4">
                    {attention.map((item, i) => (
                        <li key={i} className="text-sm">
                            <span className="text-amber-600 mr-1.5">●</span>
                            <Link href={item.href} className="text-slate-700 hover:text-blue-700 hover:underline">{item.text}</Link>
                        </li>
                    ))}
                </ul>
            )}

            <div className="flex flex-wrap items-center gap-3">
                <Link href={next_action.href} className="btn-primary text-sm">{next_action.label} →</Link>
                <p className="text-sm text-slate-500">{next_action.hint}</p>
            </div>
        </div>
    )
}

export default function Dashboard({ stats, recent_sessions, attendance_trend, term_label, fees, system_health, setup, lifecycle, metrics }) {
    const attColor = stats?.attendance_pct >= 90 ? 'green' : stats?.attendance_pct >= 75 ? 'amber' : 'red'

    return (
        <>
            <Head title="Dashboard" />
            <AdminLayout title="Dashboard">
                <div className="space-y-6">
                    <div className="flex items-center justify-between gap-2">
                        <div className="flex items-center gap-2">
                            <span className="badge-blue capitalize">{term_label}</span>
                            <span className="text-xs text-slate-500">
                                {metrics?.context?.session?.name ?? 'Current academic period'}
                                {metrics?.term_stage?.label ? ` · ${metrics.term_stage.label}` : ''}
                                {metrics?.totals ? ` · ${metrics.totals.levels_active} active level(s)` : ''}
                            </span>
                        </div>
                        {system_health && (
                            <span className={`${HEALTH_BADGE_CLASS[system_health.status] ?? 'badge-gray'} text-xs capitalize`}>
                                System: {system_health.status}
                            </span>
                        )}
                    </div>


                    {setup && !setup.complete && (
                        <div className="card p-5 border-2 border-blue-600 bg-blue-50">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="min-w-0">
                                    <h3 className="font-semibold text-slate-800">Finish setting up your school — {setup.percent}% done</h3>
                                    <p className="text-sm text-slate-600 mt-1">
                                        Next step: <strong>{setup.next_step.label}</strong>. {setup.next_step.description}
                                    </p>
                                    <div className="w-full max-w-md bg-white rounded-full h-2.5 overflow-hidden mt-3" role="progressbar"
                                        aria-valuenow={setup.percent} aria-valuemin="0" aria-valuemax="100">
                                        <div className="bg-blue-700 h-full rounded-full" style={{ width: `${setup.percent}%` }} />
                                    </div>
                                </div>
                                <Link href="/admin/setup" className="btn-primary text-sm shrink-0">Continue setup →</Link>
                            </div>
                        </div>
                    )}

                    {lifecycle && <LifecycleCard lifecycle={lifecycle} />
                    <GuidanceCard items={metrics?.alerts ?? []} stage={metrics?.term_stage?.label} title="Your school's next priority" />}

                    <div className="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4">
                        <StatCard label="Students"     value={stats?.students}      color="blue"   href="/admin/students" sub="active enrolment" />
                        <StatCard label="Teachers"     value={stats?.teachers}      color="purple" href="/admin/teachers" sub="on staff" />
                        <StatCard label="Classes"      value={stats?.classes}       color="slate"  href="/admin/classes"  sub="active" />
                        <StatCard label="Present Today" value={stats?.present_today} color="green"  sub="across all classes" />
                        <StatCard label="Absent Today"  value={stats?.absent_today}  color="red"    sub="across all classes" />
                        <StatCard label="Attendance %"  value={stats?.attendance_pct !== null ? `${stats?.attendance_pct}%` : '—'} color={attColor}
                            sub={`${stats?.classes_marked}/${stats?.classes_total} classes marked`} />
                    </div>

                    {fees && (
                        <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                            <StatCard label="Invoiced This Term"   value={formatNaira(fees.invoiced ?? fees.total_billed)} color="blue" href="/admin/fees/summary"
                                sub={fees.invoice_count !== undefined ? `${fees.invoice_count} invoice(s)` : undefined} />
                            <StatCard label="Collected"            value={formatNaira(fees.collected)} color="green" href="/admin/fees/summary"
                                sub={fees.collection_pct !== null && fees.collection_pct !== undefined ? `${fees.collection_pct}% of invoiced` : undefined} />
                            <StatCard label="Outstanding"          value={formatNaira(fees.outstanding ?? fees.total_outstanding)} color="red" href="/admin/fees/invoices" />
                            <StatCard label="Overdue Invoices"     value={fees.overdue_count}                  color="amber" href="/admin/fees/invoices?status=overdue" />
                        </div>
                    )}

                    {metrics?.per_level?.length > 0 && (
                        <section className="card p-5 overflow-x-auto">
                            <h3 className="font-semibold text-slate-800 mb-3">School levels</h3>
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b text-left text-slate-500">
                                        <th className="py-2 pr-4">Level</th><th className="py-2 pr-4">Students</th>
                                        <th className="py-2 pr-4">Teachers</th><th className="py-2 pr-4">Classes</th>
                                        <th className="py-2 pr-4">Attendance today</th><th className="py-2">Report progress</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {metrics.per_level.map(level => (
                                        <tr key={level.id} className="border-b last:border-0">
                                            <td className="py-2.5 pr-4 font-medium text-slate-800">
                                                {level.name} {!level.is_active && <span className="badge-gray text-xs ml-1">inactive</span>}
                                            </td>
                                            <td className="py-2.5 pr-4">{level.students}</td>
                                            <td className="py-2.5 pr-4">{level.teachers}</td>
                                            <td className="py-2.5 pr-4">{level.classes}</td>
                                            <td className="py-2.5 pr-4">
                                                {level.attendance_today_pct !== null ? `${level.attendance_today_pct}%` : '—'}
                                                <span className="text-slate-400"> ({level.classes_marked}/{level.classes_total} classes)</span>
                                            </td>
                                            <td className="py-2.5">
                                                {level.report_percent_entered}% marks · {level.report_cards_published}/{level.report_cards_total} published
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </section>
                    )}

                    {metrics && (
                        <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
                            <AttendanceToday attendance={metrics.attendance_today} title="Attendance monitoring — today" />
                            <ReportProgress report={metrics.report_progress} />
                            <ActionCenter title="Pending actions & alerts"
                                items={(metrics.alerts ?? []).map(a => ({ text: a.text, href: a.href }))} />
                            <Deadlines items={metrics.deadlines} />
                        </div>
                    )}
                    <Announcements items={metrics?.announcements} />

                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
                        {attendance_trend?.length > 0 && (
                            <div className="card p-5">
                                <h3 className="font-semibold text-slate-800 mb-4">Attendance Trend — Last 14 Days</h3>
                                <div className="flex items-end gap-1.5 h-24">
                                    {attendance_trend.map((day, i) => <TrendBar key={i} day={day} />)}
                                </div>
                                <div className="flex gap-4 mt-3 text-xs text-slate-500">
                                    <span className="flex items-center gap-1"><span className="w-2.5 h-2.5 rounded-sm bg-green-500 inline-block" />≥90%</span>
                                    <span className="flex items-center gap-1"><span className="w-2.5 h-2.5 rounded-sm bg-amber-500 inline-block" />75–90%</span>
                                    <span className="flex items-center gap-1"><span className="w-2.5 h-2.5 rounded-sm bg-red-500 inline-block" />&lt;75%</span>
                                </div>
                            </div>
                        )}

                        <div className="card p-5">
                            <div className="flex items-center justify-between mb-4">
                                <h3 className="font-semibold text-slate-800">Recent Exam Sessions</h3>
                                <Link href="/admin/results" className="text-xs text-blue-700 hover:underline">View all →</Link>
                            </div>
                            {!recent_sessions?.length ? (
                                <p className="text-sm text-slate-500">No exam sessions yet.</p>
                            ) : recent_sessions.map(s => (
                                <div key={s.id} className="flex items-center justify-between py-2 px-3 bg-slate-50 rounded-lg mb-2">
                                    <div>
                                        <p className="text-sm font-medium text-slate-800 truncate max-w-48">{s.name}</p>
                                        <p className="text-xs text-slate-400">{s.class?.name} · {s.term?.replace('_', ' ')} {s.year}</p>
                                    </div>
                                    <span className={s.is_published ? 'badge-green' : 'badge-gray'}>
                                        {s.is_published ? 'Published' : 'Draft'}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </div>

                    {metrics?.quick_actions
                        ? <QuickActions actions={metrics.quick_actions} />
                        : (
                            <div className="card p-5">
                                <h3 className="font-semibold text-slate-800 mb-4">Quick Actions</h3>
                                <div className="flex flex-wrap gap-3">
                                    {[
                                        ['/admin/setup',                   'Setup wizard'],
                                        ['/admin/attendance',              'Take Attendance'],
                                        ['/admin/students/create',         'Enrol Student'],
                                        ['/admin/results/sessions/create', 'New Exam Session'],
                                        ['/admin/report-cards',            'Report Cards'],
                                    ].map(([href, label]) => (
                                        <Link key={href} href={href} className="btn-secondary text-sm">{label}</Link>
                                    ))}
                                </div>
                            </div>
                        )}
                </div>
            </AdminLayout>
        </>
    )
}
