import { Head, Link } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { Panel, Ring } from '../../components/dashboard/MetricSections'

const PROGRESS_LABEL = { emerging: 'Emerging', developing: 'Developing', secure: 'Secure' }

export default function StudentDashboard({ student, report_cards, developmental_reports = [], nursery_term_summaries = [], attendance, portal_context = {} }) {
    const learnerTerm = portal_context.learner_term ?? 'learner'
    const learnerLabel = `${learnerTerm.charAt(0).toUpperCase()}${learnerTerm.slice(1)} Portal`
    const levelCode = portal_context.level_code
    const learnerProfileLabel = `${learnerTerm.charAt(0).toUpperCase()}${learnerTerm.slice(1)} profile`
    const portalSummary = levelCode === 'nursery'
        ? 'Your class, attendance and published progress reports.'
        : levelCode === 'primary'
            ? 'Your class, attendance and school reports.'
            : 'Your class, attendance and academic results.'
    const reportHeading = levelCode === 'nursery'
        ? 'Developmental progress'
        : levelCode === 'primary'
            ? 'My school reports'
            : 'My report cards'
    const attColor = attendance?.percentage >= 90
        ? 'text-green-700'
        : attendance?.percentage >= 75
            ? 'text-amber-600'
            : 'text-red-600'

    return (
        <>
            <Head title={learnerLabel} />
            <AdminLayout title={learnerLabel}>
                <div className="max-w-3xl space-y-5">
                    <div>
                        <p className="eyebrow">{portal_context.level_name ?? (levelCode === 'nursery' ? 'Nursery' : levelCode === 'primary' ? 'Primary' : levelCode === 'secondary' ? 'Secondary' : 'School')} · {learnerProfileLabel}</p>
                        <p className="mt-1 text-sm text-slate-500">{portalSummary}</p>
                    </div>
                    {/* Profile card */}
                    {student ? (
                        <div className="panel flex items-center gap-4 px-5 py-5">
                            <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full text-base font-bold text-white" style={{ background: 'var(--ink-800)' }}>
                                {student.first_name?.[0]}{student.last_name?.[0]}
                            </div>
                            <div>
                                <div>
                                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">{portal_context.level_name ?? (levelCode === 'nursery' ? 'Nursery' : levelCode === 'primary' ? 'Primary' : levelCode === 'secondary' ? 'Secondary' : 'School')}</p>
                                    <h2 className="font-semibold text-slate-900">{student.full_name}</h2>
                                </div>
                                <p className="text-sm text-slate-500 font-mono">{student.admission_number}</p>
                                <p className="text-sm text-slate-500">
                                    {student.class?.name ?? '—'}
                                    {student.stream ? ` · ${student.stream.name}` : ''}
                                </p>
                            </div>
                        </div>
                    ) : (
                        <div className="card p-5 text-sm text-slate-500">
                            Your {learnerTerm} profile has not been linked. Contact your administrator.
                        </div>
                    )}

                    {/* Attendance summary */}
                    {attendance && (
                        <div className="panel px-5 py-5">
                            <h3 className="panel-title mb-4">Attendance</h3>
                            <div className="flex flex-wrap items-center gap-x-10 gap-y-4">
                                <Ring percent={attendance.percentage} label="Attendance rate" sub="Last 90 days" />
                                <dl className="grid flex-1 grid-cols-3 gap-4">
                                    <div><dt className="kpi-label">Days present</dt><dd className="kpi-value !text-xl text-green-700">{attendance.present}</dd></div>
                                    <div><dt className="kpi-label">Days absent</dt><dd className="kpi-value !text-xl text-red-700">{attendance.absent}</dd></div>
                                    <div><dt className="kpi-label">Total days</dt><dd className="kpi-value !text-xl">{attendance.total}</dd></div>
                                </dl>
                            </div>
                        </div>
                    )}

                    {levelCode === 'nursery' ? (
                        <div className="panel px-5 py-5">
                            <h3 className="panel-title mb-4">My developmental progress</h3>
                            {!!nursery_term_summaries.length && (
                                <div className="mb-4 space-y-3">
                                    {nursery_term_summaries.map(summary => (
                                        <article key={summary.id} className="rounded-xl border border-slate-200 px-4 py-3">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <p className="text-sm font-semibold text-slate-800">
                                                    {summary.snapshot?.session_name} · {summary.snapshot?.term_name} summary
                                                </p>
                                                {summary.published_at && <span className="text-xs text-slate-400">Published {new Date(summary.published_at).toLocaleDateString()}</span>}
                                            </div>
                                            {summary.teacher_comment && (
                                                <p className="mt-2 whitespace-pre-wrap text-sm leading-relaxed text-slate-700">{summary.teacher_comment}</p>
                                            )}
                                            {(summary.snapshot?.areas ?? []).map(area => (
                                                <div key={area.name} className="mt-3">
                                                    <p className="text-sm font-medium text-slate-800">{area.name}</p>
                                                    {area.observations.map((obs, i) => (
                                                        <p key={i} className="mt-1 whitespace-pre-wrap text-sm leading-relaxed text-slate-700">{obs.summary}</p>
                                                    ))}
                                                    {area.milestones.map((milestone, i) => (
                                                        <p key={i} className="mt-1 text-sm text-slate-700">
                                                            {milestone.statement} — <span className="font-medium">{PROGRESS_LABEL[milestone.progress] ?? milestone.progress}</span>
                                                        </p>
                                                    ))}
                                                </div>
                                            ))}
                                        </article>
                                    ))}
                                </div>
                            )}
                            {!developmental_reports.length && !nursery_term_summaries.length ? (
                                <p className="text-sm text-slate-500">Your teacher has not published a progress summary yet.</p>
                            ) : (
                                <div className="space-y-3">
                                    {developmental_reports.map(report => (
                                        <article key={report.id} className="rounded-xl border border-slate-100 px-4 py-3">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <p className="text-sm font-semibold text-slate-800">{report.learning_area}</p>
                                                <span className="text-xs text-slate-400">{report.observed_on ? new Date(report.observed_on).toLocaleDateString() : ''}</span>
                                            </div>
                                            <p className="mt-2 whitespace-pre-wrap text-sm leading-relaxed text-slate-700">{report.public_summary}</p>
                                            {report.published_at && <p className="mt-2 text-[11px] text-slate-400">Published {new Date(report.published_at).toLocaleDateString()}</p>}
                                        </article>
                                    ))}
                                </div>
                            )}
                        </div>
                    ) : (
                        <div className="panel px-5 py-5">
                            <h3 className="panel-title mb-4">{reportHeading}</h3>
                            {!report_cards?.length ? (
                                <p className="text-sm text-slate-500">No published reports are available yet. Your school will display them here when they are released.</p>
                            ) : (
                                <div className="space-y-3">
                                    {report_cards.map(card => (
                                        <div key={card.id} className="flex items-center justify-between px-4 py-3 rounded-[10px] border border-slate-100">
                                            <div>
                                                <p className="text-sm font-medium text-slate-800">{card.exam_session?.name}</p>
                                                <p className="text-xs text-slate-400">
                                                    {card.exam_session?.term?.replace('_', ' ')} · {card.exam_session?.year}
                                                    {card.published_at && ` · Published ${new Date(card.published_at).toLocaleDateString()}`}
                                                </p>
                                            </div>
                                            <div className="flex items-center gap-3">
                                                {card.snapshot?.results?.mean_grade && <span className="text-lg font-bold text-blue-700">{card.snapshot.results.mean_grade}</span>}
                                                <span className="badge-green">Published</span>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                            <div className="mt-4 pt-4 border-t border-slate-100">
                                <p className="text-xs text-slate-500 mb-2">Use the report PIN provided by your school to open a published report.</p>
                                <Link href="/portal/pin" className="btn-primary btn-sm">Enter PIN to View Report Card →</Link>
                            </div>
                        </div>
                    )}
                </div>
            </AdminLayout>
        </>
    )
}
