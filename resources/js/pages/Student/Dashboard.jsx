import { Head, Link } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { Panel, Ring } from '../../components/dashboard/MetricSections'

const PROGRESS_LABEL = { emerging: 'Emerging', developing: 'Developing', secure: 'Secure' }

export default function StudentDashboard({ student, report_cards, developmental_reports = [], nursery_term_summaries = [], attendance, portal_context = {}, pupil_home = null }) {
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
                <div className="space-y-5">
                    <div>
                        <p className="eyebrow">{portal_context.level_name ?? (levelCode === 'nursery' ? 'Nursery' : levelCode === 'primary' ? 'Primary' : levelCode === 'secondary' ? 'Secondary' : 'School')} · {learnerProfileLabel}</p>
                        <p className="mt-1 text-sm text-slate-500">{portalSummary}</p>
                    </div>
                    {/* Profile card */}
                    {student ? (
                        <div className="panel flex items-center gap-4 px-5 py-5">
                            {pupil_home?.school?.logo_url && (
                                <img src={pupil_home.school.logo_url} alt="" className="h-12 w-12 shrink-0 rounded-full object-contain" />
                            )}
                            {student.photo_url ? (
                                <img src={student.photo_url} alt="" className="h-14 w-14 shrink-0 rounded-full object-cover" />
                            ) : (
                            <div className="flex h-14 w-14 shrink-0 items-center justify-center rounded-full text-base font-bold text-white" style={{ background: 'var(--ink-800)' }}>
                                {student.first_name?.[0]}{student.last_name?.[0]}
                            </div>
                            )}
                            <div>
                                <div>
                                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">{portal_context.level_name ?? (levelCode === 'nursery' ? 'Nursery' : levelCode === 'primary' ? 'Primary' : levelCode === 'secondary' ? 'Secondary' : 'School')}</p>
                                    <h2 className="font-semibold text-slate-900">{student.full_name}</h2>
                                </div>
                                <p className="text-sm text-slate-500 font-mono">{student.admission_number}</p>
                                <p className="text-sm text-slate-500">
                                    {student.class?.name ?? '—'}
                                    {student.stream ? ` · ${student.stream.name}` : ''}
                                    {pupil_home?.session ? ` · ${pupil_home.session.name}` : ''}
                                    {pupil_home?.term ? ` · ${pupil_home.term.name}` : ''}
                                </p>
                                {pupil_home?.school?.name && <p className="text-sm text-slate-500">{pupil_home.school.name}</p>}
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
                            <div className="flex flex-col items-start gap-4 sm:flex-row sm:flex-wrap sm:items-center sm:gap-x-10">
                                <Ring percent={attendance.percentage} label="Attendance rate" sub="Last 90 days" />
                                <dl className="grid w-full flex-1 grid-cols-3 gap-2 sm:gap-4">
                                    <div><dt className="kpi-label">Days present</dt><dd className="kpi-value !text-xl text-green-700">{attendance.present}</dd></div>
                                    <div><dt className="kpi-label">Days absent</dt><dd className="kpi-value !text-xl text-red-700">{attendance.absent}</dd></div>
                                    <div><dt className="kpi-label">Total days</dt><dd className="kpi-value !text-xl">{attendance.total}</dd></div>
                                </dl>
                            </div>
                        </div>
                    )}

                    {levelCode === 'nursery' && pupil_home && (
                        <>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <Link href="/portal/pin" className="btn-primary flex min-h-16 items-center justify-center rounded-2xl px-5 text-base font-semibold">
                                    My Results (PIN)
                                </Link>
                                <a href="#my-news" className="btn-secondary flex min-h-16 items-center justify-center rounded-2xl px-5 text-base font-semibold">School News</a>
                                <a href="#my-calendar" className="btn-secondary flex min-h-16 items-center justify-center rounded-2xl px-5 text-base font-semibold">My Calendar</a>
                            </div>
                            <p className="text-sm text-slate-500">Ask a grown-up to help you open your results with the PIN from school.</p>

                            <div id="my-news" className="panel px-5 py-5">
                                <h3 className="panel-title mb-4">School news</h3>
                                {pupil_home.announcements.length ? pupil_home.announcements.map(a => (
                                    <article key={a.id} className="mb-3 rounded-xl border border-slate-200 px-4 py-3">
                                        <p className="font-semibold text-slate-800">{a.title}{a.targeted && <span className="ml-2 badge-blue">my class</span>}</p>
                                        <p className="mt-1 whitespace-pre-wrap text-slate-600">{a.body}</p>
                                    </article>
                                )) : <p className="text-sm text-slate-500">No news right now.</p>}
                                {!!pupil_home.activities.length && (<>
                                    <h4 className="mb-2 mt-4 font-semibold text-slate-800">Activities & homework</h4>
                                    {pupil_home.activities.map(a => (
                                        <article key={a.id} className="mb-2 rounded-xl border border-slate-100 px-4 py-3">
                                            <p className="font-medium text-slate-800">{a.title} <span className="badge-gray">{a.kind}</span></p>
                                            <p className="mt-1 text-slate-600">{a.instructions}</p>
                                            {a.due_on && <p className="text-xs text-slate-400">Due {a.due_on}</p>}
                                        </article>
                                    ))}
                                </>)}
                            </div>

                            <div id="my-calendar" className="panel px-5 py-5">
                                <h3 className="panel-title mb-4">My calendar</h3>
                                <ul className="space-y-2 text-sm">
                                    {pupil_home.calendar_terms.map(t => (
                                        <li key={t.id}><strong>{t.name}</strong>{t.is_current && <span className="ml-2 badge-green">now</span>}
                                            <span className="block text-slate-500">
                                                {t.resumption_date ? `School resumes ${t.resumption_date} · ` : ''}
                                                {t.start_date} – {t.end_date}
                                                {t.result_publication_date ? ` · Results ${t.result_publication_date}` : ''}
                                            </span></li>
                                    ))}
                                    {pupil_home.events.map(e => (
                                        <li key={e.id}><strong>{e.title}</strong> <span className="badge-gray">{e.category}</span>
                                            {e.is_school_closed && <span className="ml-1 badge-red">school closed</span>}
                                            <span className="block text-slate-500">{e.starts_on}{e.ends_on !== e.starts_on ? ` – ${e.ends_on}` : ''}</span></li>
                                    ))}
                                </ul>
                                {!pupil_home.calendar_terms.length && !pupil_home.events.length && (
                                    <p className="text-sm text-slate-500">No calendar dates published yet.</p>
                                )}
                            </div>

                            <div className="panel px-5 py-5">
                                <h3 className="panel-title mb-4">My results & history</h3>
                                {pupil_home.published_results.length ? pupil_home.published_results.map(r => (
                                    <p key={r.id} className="mb-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                                        <span>{r.session_name} · {String(r.term ?? '').replace('_', ' ')} {r.year}</span>
                                        <Link href="/portal/pin" className="btn-secondary btn-sm min-h-11">Open with PIN</Link>
                                    </p>
                                )) : <p className="text-sm text-slate-500">No published results yet. Your teacher will tell you when they are ready.</p>}
                                {!!pupil_home.history.length && (
                                    <ul className="mt-3 space-y-1 text-sm text-slate-600">
                                        {pupil_home.history.map(h => (
                                            <li key={h.id}>{h.session_name ?? 'Session'} · {h.class_name ?? 'Class'} · {h.status}</li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        </>
                    )}

                    {levelCode === 'primary' && pupil_home && (
                        <>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <Link href="/portal/pin" className="btn-primary flex min-h-16 items-center justify-center rounded-2xl px-5 text-base font-semibold">
                                    My Results (PIN)
                                </Link>
                                <a href="#my-homework" className="btn-secondary flex min-h-16 items-center justify-center rounded-2xl px-5 text-base font-semibold">My Homework</a>
                                <a href="#my-timetable" className="btn-secondary flex min-h-16 items-center justify-center rounded-2xl px-5 text-base font-semibold">My Timetable</a>
                            </div>

                            <div id="my-homework" className="panel px-5 py-5">
                                <h3 className="panel-title mb-4">Homework & activities</h3>
                                {pupil_home.activities.length ? pupil_home.activities.map(a => (
                                    <article key={a.id} className="mb-2 rounded-xl border border-slate-100 px-4 py-3">
                                        <p className="font-medium text-slate-800">{a.title} <span className="badge-gray">{a.kind}</span>
                                            {a.subject && <span className="ml-1 badge-gray">{a.subject}</span>}</p>
                                        <p className="mt-1 text-slate-600">{a.instructions}</p>
                                        <p className="text-xs text-slate-400">Set {a.assigned_on}{a.due_on ? ` · due ${a.due_on}` : ''}</p>
                                        {a.attachment_name && <a className="text-sm underline" href={`/portal/activities/${a.id}/attachment`}>{a.attachment_name}</a>}
                                    </article>
                                )) : <p className="text-sm text-slate-500">No homework right now.</p>}
                            </div>

                            <div id="my-timetable" className="panel px-5 py-5">
                                <h3 className="panel-title mb-4">My timetable</h3>
                                {pupil_home.class_timetable.length ? (
                                    <div className="overflow-x-auto"><table className="table">
                                        <thead><tr><th>Day</th><th>Time</th><th>Subject</th></tr></thead>
                                        <tbody>{pupil_home.class_timetable.map(e => (
                                            <tr key={e.id}><td>{e.day}</td><td>{e.start_time}–{e.end_time}</td><td><strong>{e.subject}</strong>{e.period_label ? ` · ${e.period_label}` : ''}</td></tr>
                                        ))}</tbody>
                                    </table></div>
                                ) : <p className="text-sm text-slate-500">Your class timetable has not been published yet.</p>}
                                {!!pupil_home.exam_timetable.length && (<>
                                    <h4 className="mb-2 mt-4 font-semibold text-slate-800">Exam timetable</h4>
                                    <ul className="space-y-1 text-sm">{pupil_home.exam_timetable.map(e => (
                                        <li key={e.id}><strong>{e.subject}</strong> · {e.exam_date}
                                            {e.starts_at ? ` · ${String(e.starts_at).slice(0, 5)}` : ''}{e.venue ? ` · ${e.venue}` : ''}</li>
                                    ))}</ul>
                                </>)}
                            </div>

                            <div className="panel px-5 py-5">
                                <h3 className="panel-title mb-4">School news & events</h3>
                                {pupil_home.announcements.length ? pupil_home.announcements.map(a => (
                                    <article key={a.id} className="mb-3 rounded-xl border border-slate-200 px-4 py-3">
                                        <p className="font-semibold text-slate-800">{a.title}{a.targeted && <span className="ml-2 badge-blue">my stream</span>}</p>
                                        <p className="mt-1 whitespace-pre-wrap text-slate-600">{a.body}</p>
                                    </article>
                                )) : <p className="text-sm text-slate-500">No news right now.</p>}
                                {!!pupil_home.events.length && (
                                    <ul className="mt-3 space-y-2 text-sm">{pupil_home.events.map(e => (
                                        <li key={e.id}><strong>{e.title}</strong> <span className="badge-gray">{e.category}</span>
                                            {e.is_school_closed && <span className="ml-1 badge-red">school closed</span>}
                                            <span className="block text-slate-500">{e.starts_on}{e.ends_on !== e.starts_on ? ` – ${e.ends_on}` : ''}</span></li>
                                    ))}</ul>
                                )}
                            </div>

                            <div className="panel px-5 py-5">
                                <h3 className="panel-title mb-4">My calendar</h3>
                                <ul className="space-y-2 text-sm">
                                    {pupil_home.calendar_terms.map(t => (
                                        <li key={t.id}><strong>{t.name}</strong>{t.is_current && <span className="ml-2 badge-green">now</span>}
                                            <span className="block text-slate-500">
                                                {t.resumption_date ? `School resumes ${t.resumption_date} · ` : ''}
                                                {t.start_date} – {t.end_date}
                                                {t.result_publication_date ? ` · Results ${t.result_publication_date}` : ''}
                                            </span></li>
                                    ))}
                                </ul>
                                {!pupil_home.calendar_terms.length && <p className="text-sm text-slate-500">No calendar dates published yet.</p>}
                            </div>

                            <div className="panel px-5 py-5">
                                <h3 className="panel-title mb-4">My published results</h3>
                                {pupil_home.published_results.length ? pupil_home.published_results.map(r => (
                                    <p key={r.id} className="mb-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                                        <span>{r.session_name} · {String(r.term ?? '').replace('_', ' ')} {r.year}</span>
                                        <Link href="/portal/pin" className="btn-secondary btn-sm min-h-11">Open with PIN</Link>
                                    </p>
                                )) : <p className="text-sm text-slate-500">No published results yet. Your teacher will tell you when they are ready.</p>}
                                {!!pupil_home.history.length && (
                                    <ul className="mt-3 space-y-1 text-sm text-slate-600">
                                        {pupil_home.history.map(h => (
                                            <li key={h.id}>{h.session_name ?? 'Session'} · {h.class_name ?? 'Class'}{h.stream_name ? ` ${h.stream_name}` : ''} · {h.status}</li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        </>
                    )}


                    {levelCode === 'secondary' && pupil_home && (
                        <>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <Link href="/portal/pin" className="btn-primary flex min-h-16 items-center justify-center rounded-2xl px-5 text-base font-semibold">
                                    My Results (PIN)
                                </Link>
                                <Link href="/portal/timetable" className="btn-secondary flex min-h-16 items-center justify-center rounded-2xl px-5 text-base font-semibold">My Timetable</Link>
                                <a href="#my-subjects" className="btn-secondary flex min-h-16 items-center justify-center rounded-2xl px-5 text-base font-semibold">My Subjects</a>
                            </div>
                            {pupil_home.profile?.status === 'graduated' && (
                                <div className="panel px-5 py-5">
                                    <h3 className="panel-title mb-2">SS3 completed</h3>
                                    <p className="text-sm text-slate-600">You have completed Secondary school
                                        {pupil_home.profile.graduated_at ? ` (${String(pupil_home.profile.graduated_at).slice(0, 10)})` : ''}.
                                        Your published results and history remain available here.</p>
                                </div>
                            )}
                            <div id="my-subjects" className="panel px-5 py-5">
                                <h3 className="panel-title mb-4">My subjects{pupil_home.class_name ? ` · ${pupil_home.class_name}` : ''}{pupil_home.stream_name ? ` ${pupil_home.stream_name}` : ''}{pupil_home.profile?.inclination ? ` · ${pupil_home.profile.inclination}` : ''}{pupil_home.profile?.arm ? ` · arm ${pupil_home.profile.arm}` : ''}</h3>
                                {pupil_home.subjects.length ? (
                                    <ul className="space-y-2 text-sm">
                                        {pupil_home.subjects.map(sub => (
                                            <li key={sub.subject_id} className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-100 px-3 py-2">
                                                <span><strong>{sub.name}</strong>{sub.code ? <span className="text-slate-500"> · {sub.code}</span> : ''}
                                                    <span className="ml-2 badge-gray">{sub.requirement}</span></span>
                                                <span className="text-slate-500">{sub.teacher ?? 'Teacher to be assigned'}</span>
                                            </li>
                                        ))}
                                    </ul>
                                ) : <p className="text-sm text-slate-500">Your class curriculum has not been configured yet. Please see your class teacher.</p>}
                                {pupil_home.curriculum && !pupil_home.curriculum.complete && (
                                    <p className="mt-3 text-xs text-amber-700">Class curriculum needs attention: {pupil_home.curriculum.problems.join('; ')}</p>
                                )}
                            </div>
                            <div className="panel px-5 py-5">
                                <h3 className="panel-title mb-4">Announcements & events</h3>
                                {pupil_home.announcements.length ? pupil_home.announcements.map(a => (
                                    <article key={a.id} className="mb-3 rounded-xl border border-slate-200 px-4 py-3">
                                        <p className="font-semibold text-slate-800">{a.title}{a.targeted && <span className="ml-2 badge-blue">my class</span>}</p>
                                        <p className="mt-1 whitespace-pre-wrap text-slate-600">{a.body}</p>
                                    </article>
                                )) : <p className="text-sm text-slate-500">No announcements right now.</p>}
                                {!!pupil_home.events.length && (
                                    <ul className="mt-3 space-y-2 text-sm">{pupil_home.events.map(e => (
                                        <li key={e.id}><strong>{e.title}</strong> <span className="badge-gray">{e.category}</span>
                                            {e.is_school_closed && <span className="ml-1 badge-red">school closed</span>}
                                            <span className="block text-slate-500">{e.starts_on}{e.ends_on !== e.starts_on ? ` – ${e.ends_on}` : ''}{e.description ? ` · ${e.description}` : ''}</span></li>
                                    ))}</ul>
                                )}
                            </div>
                            <div className="panel px-5 py-5">
                                <h3 className="panel-title mb-4">My calendar</h3>
                                <ul className="space-y-2 text-sm">
                                    {pupil_home.calendar_terms.map(t => (
                                        <li key={t.id}><strong>{t.name}</strong>{t.is_current && <span className="ml-2 badge-green">now</span>}
                                            <span className="block text-slate-500">
                                                {t.resumption_date ? `School resumes ${t.resumption_date} · ` : ''}
                                                {t.start_date} – {t.end_date}
                                                {t.result_publication_date ? ` · Results ${t.result_publication_date}` : ''}
                                            </span></li>
                                    ))}
                                </ul>
                                {!pupil_home.calendar_terms.length && <p className="text-sm text-slate-500">No calendar dates published yet.</p>}
                                {!!pupil_home.exam_timetable.length && (<>
                                    <h4 className="mb-2 mt-4 font-semibold text-slate-800">Exam timetable</h4>
                                    <ul className="space-y-1 text-sm">{pupil_home.exam_timetable.map(e => (
                                        <li key={e.id}><strong>{e.subject}</strong> · {e.exam_date}
                                            {e.starts_at ? ` · ${String(e.starts_at).slice(0, 5)}` : ''}{e.venue ? ` · ${e.venue}` : ''}</li>
                                    ))}</ul>
                                </>)}
                            </div>
                            <div className="panel px-5 py-5">
                                <h3 className="panel-title mb-4">My published results & history</h3>
                                {pupil_home.published_results.length ? pupil_home.published_results.map(r => (
                                    <p key={r.id} className="mb-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                                        <span>{r.session_name} · {String(r.term ?? '').replace('_', ' ')} {r.year}</span>
                                        <Link href="/portal/pin" className="btn-secondary btn-sm min-h-11">Open with PIN</Link>
                                    </p>
                                )) : <p className="text-sm text-slate-500">No published results yet. Unpublished results are never shown here.</p>}
                                {!!pupil_home.progression_history.length && (
                                    <ul className="mt-3 space-y-1 text-sm text-slate-600">
                                        {pupil_home.progression_history.map(h => (
                                            <li key={h.id}>{h.from_class ?? '—'}{h.to_class ? ` → ${h.to_class}${h.to_stream ? ` ${h.to_stream}` : ''}` : ''} · {h.status} · {h.from_year}→{h.to_year}</li>
                                        ))}
                                    </ul>
                                )}
                                {!!pupil_home.history.length && (
                                    <ul className="mt-2 space-y-1 text-sm text-slate-500">
                                        {pupil_home.history.map(h => (
                                            <li key={h.id}>{h.session_name ?? 'Session'} · {h.class_name ?? 'Class'}{h.stream_name ? ` ${h.stream_name}` : ''} · {h.status}</li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        </>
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
