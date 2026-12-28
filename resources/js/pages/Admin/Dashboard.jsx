import { Head, Link } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { formatNaira } from '../../hooks/useCurrency'
import {
    ActionCenter, Announcements, AttendanceToday, Deadlines,
    Kpi, Panel, ProgressBar, QuickActions, ReportProgress, Ring,
} from '../../components/dashboard/MetricSections'

function TrendBar({ day }) {
    const total = (day.present ?? 0) + (day.absent ?? 0)
    const pct = total > 0 ? Math.round((day.present / total) * 100) : 0
    const color = pct >= 90 ? 'bg-green-600' : pct >= 75 ? 'bg-blue-700' : pct >= 50 ? 'bg-amber-500' : 'bg-red-500'
    return (
        <div className="flex flex-1 flex-col items-center gap-1.5" title={`${new Date(day.date).toLocaleDateString('en-NG')}: ${pct}% present`}>
            <span className="text-[11px] font-semibold text-slate-600 tnum">{pct}%</span>
            <div className="flex w-full items-end overflow-hidden rounded-md bg-slate-100" style={{ height: 64 }}>
                <div className={`${color} w-full rounded-md transition-[height] duration-500`} style={{ height: `${Math.max(pct, 3)}%` }} />
            </div>
            <span className="text-[11px] text-slate-400">
                {new Date(day.date).toLocaleDateString('en-NG', { weekday: 'narrow' })}
            </span>
        </div>
    )
}

const HEALTH_BADGE_CLASS = { healthy: 'badge-green', warning: 'badge-orange', critical: 'badge-red' }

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
        <section className="panel px-5 py-5">
            <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="panel-title">Term progress</h3>
                    {session && term && <p className="panel-sub">{session.name} · {term.name}</p>}
                </div>
                <span className="badge-blue">{lifecycle.phase_label}</span>
            </div>

            <ol className="mb-5 flex flex-wrap items-center gap-y-2" aria-label="Term lifecycle">
                {phases.map((p, i) => (
                    <li key={p.key} className="flex items-center" aria-current={i === currentIndex ? 'step' : undefined}>
                        <span className={`whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-medium ${
                            i < currentIndex ? 'bg-green-50 text-green-700'
                                : i === currentIndex ? 'bg-blue-700 text-white'
                                : 'bg-slate-100 text-slate-500'}`}>
                            {i < currentIndex ? '✓ ' : ''}{p.label}
                        </span>
                        {i < phases.length - 1 && <span className="mx-1 text-slate-300" aria-hidden="true">→</span>}
                    </li>
                ))}
            </ol>

            {signals.results_expected > 0 && (
                <div className="mb-4 max-w-xl">
                    <ProgressBar
                        percent={Math.round((signals.results_entered / signals.results_expected) * 100)}
                        label={`Results entered ${signals.results_entered}/${signals.results_expected}${signals.report_cards_published > 0 ? ` · ${signals.report_cards_published} report card(s) published` : ''}`} />
                </div>
            )}

            {attention.length > 0 && (
                <ul className="-mx-3 mb-4 divide-y divide-slate-50">
                    {attention.map((item, i) => (
                        <li key={i}>
                            <Link href={item.href} className="row-link group">
                                <span className="flex min-w-0 gap-2.5">
                                    <span className="attention-dot" aria-hidden="true" />
                                    <span className="text-slate-700 group-hover:text-blue-800">{item.text}</span>
                                </span>
                                <span className="shrink-0 text-slate-300 group-hover:text-blue-700" aria-hidden="true">→</span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}

            <div className="flex flex-wrap items-center gap-3">
                <Link href={next_action.href} className="btn-primary btn-sm">{next_action.label} →</Link>
                <p className="text-sm text-slate-500">{next_action.hint}</p>
            </div>
        </section>
    )
}

export default function Dashboard({ stats, recent_sessions, attendance_trend, term_label, fees, system_health, setup, lifecycle, metrics }) {
    return (
        <>
            <Head title="Dashboard" />
            <AdminLayout title="Dashboard">
                <div className="space-y-5">
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <p className="eyebrow">Whole-school overview</p>
                            <h2 className="mt-1 text-[22px] font-semibold capitalize leading-tight text-slate-900">{term_label}</h2>
                            <p className="mt-1 text-[13px] text-slate-500">
                                {metrics?.context?.session?.name ?? 'Current academic period'}
                                {metrics?.term_stage?.label ? ` · ${metrics.term_stage.label}` : ''}
                                {metrics?.totals ? ` · ${metrics.totals.levels_active} active level(s)` : ''}
                            </p>
                        </div>
                        {system_health && (
                            <span className={`${HEALTH_BADGE_CLASS[system_health.status] ?? 'badge-gray'} capitalize`}>
                                System: {system_health.status}
                            </span>
                        )}
                    </div>

                    {setup && !setup.complete && (
                        <div className="panel px-5 py-5" style={{ borderColor: '#b9ccf5', background: 'linear-gradient(180deg,#fbfcff,#f2f6fe)' }}>
                            <div className="flex flex-wrap items-center justify-between gap-4">
                                <div className="min-w-0">
                                    <h3 className="panel-title">Finish setting up your school — {setup.percent}% done</h3>
                                    <p className="mt-1 text-sm text-slate-600">
                                        Next step: <strong>{setup.next_step.label}</strong>. {setup.next_step.description}
                                    </p>
                                    <div className="mt-3 max-w-md">
                                        <ProgressBar percent={setup.percent} label="Setup progress" />
                                    </div>
                                </div>
                                <Link href="/admin/setup" className="btn-primary btn-sm shrink-0">Continue setup →</Link>
                            </div>
                        </div>
                    )}

                    {lifecycle && <LifecycleCard lifecycle={lifecycle} />}

                    <div className="kpi-strip grid-cols-2 sm:grid-cols-3 xl:grid-cols-6">
                        <Kpi label="Students" value={stats?.students} href="/admin/students" sub="active enrolment" />
                        <Kpi label="Teachers" value={stats?.teachers} href="/admin/teachers" sub="on staff" />
                        <Kpi label="Classes" value={stats?.classes} href="/admin/classes" sub="active" />
                        <Kpi label="Present today" value={stats?.present_today} sub="across all classes" tone="good" />
                        <Kpi label="Absent today" value={stats?.absent_today} sub="across all classes" tone={stats?.absent_today > 0 ? 'bad' : undefined} />
                        <Kpi label="Attendance"
                            value={stats?.attendance_pct !== null && stats?.attendance_pct !== undefined ? `${stats.attendance_pct}%` : '—'}
                            sub={`${stats?.classes_marked}/${stats?.classes_total} classes marked`} />
                    </div>

                    {fees && (
                        <Panel title="Fees — this term" sub="Invoiced, collected and outstanding"
                            action={<Link href="/admin/fees/summary" className="panel-link">Fee summary →</Link>}>
                            <div className="flex flex-wrap items-center gap-x-10 gap-y-5">
                                <Ring percent={fees.collection_pct ?? null} label="Collected"
                                    sub={fees.invoice_count !== undefined ? `${fees.invoice_count} invoice(s) issued` : undefined} />
                                <dl className="grid flex-1 grid-cols-2 gap-x-6 gap-y-4 lg:grid-cols-4">
                                    <div><dt className="kpi-label">Invoiced</dt><dd className="kpi-value !text-xl">{formatNaira(fees.invoiced ?? fees.total_billed)}</dd></div>
                                    <div><dt className="kpi-label">Collected</dt><dd className="kpi-value !text-xl text-green-700">{formatNaira(fees.collected)}</dd></div>
                                    <div><dt className="kpi-label">Outstanding</dt><dd className="kpi-value !text-xl text-red-700">{formatNaira(fees.outstanding ?? fees.total_outstanding)}</dd></div>
                                    <div>
                                        <dt className="kpi-label">Overdue invoices</dt>
                                        <dd className="kpi-value !text-xl">
                                            <Link href="/admin/fees/invoices?status=overdue" className="hover:text-blue-800">{fees.overdue_count}</Link>
                                        </dd>
                                    </div>
                                </dl>
                            </div>
                        </Panel>
                    )}

                    {metrics?.per_level?.length > 0 && (
                        <section className="panel overflow-hidden">
                            <div className="panel-head"><h3 className="panel-title">School levels</h3></div>
                            <div className="overflow-x-auto">
                                <table className="table">
                                    <thead>
                                        <tr><th>Level</th><th>Students</th><th>Teachers</th><th>Classes</th><th>Attendance today</th><th>Report progress</th></tr>
                                    </thead>
                                    <tbody>
                                        {metrics.per_level.map(level => (
                                            <tr key={level.id}>
                                                <td className="font-medium text-slate-800">
                                                    {level.name} {!level.is_active && <span className="badge-gray ml-1">inactive</span>}
                                                </td>
                                                <td>{level.students}</td>
                                                <td>{level.teachers}</td>
                                                <td>{level.classes}</td>
                                                <td>
                                                    {level.attendance_today_pct !== null ? `${level.attendance_today_pct}%` : '—'}
                                                    <span className="text-slate-400"> ({level.classes_marked}/{level.classes_total} classes)</span>
                                                </td>
                                                <td>{level.report_percent_entered}% marks · {level.report_cards_published}/{level.report_cards_total} published</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    )}

                    {metrics && (
                        <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                            <AttendanceToday attendance={metrics.attendance_today} title="Attendance monitoring — today" />
                            <ReportProgress report={metrics.report_progress} />
                            <ActionCenter items={(metrics.alerts ?? []).map(a => ({ text: a.text, href: a.href }))} />
                            <Deadlines items={metrics.deadlines} />
                        </div>
                    )}
                    <Announcements items={metrics?.announcements} />

                    <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                        {attendance_trend?.length > 0 && (
                            <Panel title="Attendance trend" sub="Present rate, last 14 days">
                                <div className="flex items-end gap-1.5">
                                    {attendance_trend.map((day, i) => <TrendBar key={i} day={day} />)}
                                </div>
                                <div className="mt-4 flex flex-wrap gap-4 border-t border-slate-50 pt-3 text-xs text-slate-500">
                                    <span className="flex items-center gap-1.5"><span className="inline-block h-2.5 w-2.5 rounded-sm bg-green-600" />≥90%</span>
                                    <span className="flex items-center gap-1.5"><span className="inline-block h-2.5 w-2.5 rounded-sm bg-blue-700" />75–90%</span>
                                    <span className="flex items-center gap-1.5"><span className="inline-block h-2.5 w-2.5 rounded-sm bg-amber-500" />50–75%</span>
                                    <span className="flex items-center gap-1.5"><span className="inline-block h-2.5 w-2.5 rounded-sm bg-red-500" />&lt;50%</span>
                                </div>
                            </Panel>
                        )}

                        <Panel title="Recent exam sessions"
                            action={<Link href="/admin/results" className="panel-link">View all →</Link>}>
                            {!recent_sessions?.length ? (
                                <p className="text-sm text-slate-500">No exam sessions yet. Create one from Results when assessments begin.</p>
                            ) : (
                                <ul className="-mx-3 divide-y divide-slate-50">
                                    {recent_sessions.map(s => (
                                        <li key={s.id} className="row-link">
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-medium text-slate-800">{s.name}</p>
                                                <p className="text-xs capitalize text-slate-400">{s.class?.name} · {s.term?.replace('_', ' ')} {s.year}</p>
                                            </div>
                                            <span className={s.is_published ? 'badge-green' : 'badge-gray'}>
                                                {s.is_published ? 'Published' : 'Draft'}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Panel>
                    </div>

                    {metrics?.quick_actions
                        ? <QuickActions actions={metrics.quick_actions} />
                        : (
                            <Panel title="Quick actions">
                                <div className="flex flex-wrap gap-2">
                                    {[
                                        ['/admin/setup', 'Setup wizard'],
                                        ['/admin/attendance', 'Take attendance'],
                                        ['/admin/students/create', 'Enrol student'],
                                        ['/admin/results/sessions/create', 'New exam session'],
                                        ['/admin/report-cards', 'Report cards'],
                                    ].map(([href, label], i) => (
                                        <Link key={href} href={href} className={i === 0 ? 'btn-primary btn-sm' : 'btn-secondary btn-sm'}>{label}</Link>
                                    ))}
                                </div>
                            </Panel>
                        )}
                </div>
            </AdminLayout>
        </>
    )
}
