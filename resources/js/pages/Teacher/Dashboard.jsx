import { Head, Link } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { ActionCenter, Announcements, Deadlines, ProgressBar, QuickActions } from '../../components/dashboard/MetricSections'

export default function TeacherDashboard({ teacher, classes, has_attendance_classes = false, pending_attendance, recent_sessions, current_session, current_assignments = [], metrics, portal_context = {}, ops_home = null }) {
    const learnerTerm = portal_context.learner_term ?? 'learner'
    const learnerPlural = `${learnerTerm}s`
    const levelNames = portal_context.levels?.map(level => level.name).filter(Boolean) ?? []
    const groupByLevel = (items, getClass = item => item.school_class ?? item) => {
        const groups = new Map()
        ;(items ?? []).forEach(item => {
            const schoolClass = getClass(item)
            const level = schoolClass?.school_level
            const key = level?.id ?? level?.code ?? 'unassigned'
            if (!groups.has(key)) groups.set(key, { key, name: level?.name ?? 'Assigned classes', code: level?.code ?? null, items: [] })
            groups.get(key).items.push(item)
        })
        return Array.from(groups.values())
    }
    const assignmentGroups = groupByLevel(current_assignments)
    const classGroups = groupByLevel(classes)
    return (
        <>
            <Head title="Teacher Dashboard" />
            <AdminLayout title="My Dashboard">
                <div className="space-y-5">
                    {/* Welcome */}
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <div className="flex items-center gap-3.5">
                            <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-sm font-bold text-white" style={{ background: 'var(--ink-800)' }}>
                                {teacher?.first_name?.[0]}{teacher?.last_name?.[0]}
                            </div>
                            <div>
                                <p className="eyebrow">{portal_context.workspace_label ?? 'Teacher workspace'}</p>
                                <h2 className="mt-0.5 text-[22px] font-semibold leading-tight text-slate-900">{teacher?.full_name ?? 'Teacher'}</h2>
                                <p className="text-[13px] text-slate-500">
                                    {[teacher?.specialization, teacher?.employee_number].filter(Boolean).join(' · ')}
                                </p>
                            </div>
                        </div>
                        {levelNames.length > 0 && (
                            <div className="flex flex-wrap gap-2" aria-label="Assigned school levels">
                                {levelNames.map(name => <span key={name} className="badge-blue text-xs">{name}</span>)}
                            </div>
                        )}
                        {pending_attendance?.length > 0 && (
                            <Link href="/teacher/attendance" className="btn-primary btn-sm">
                                Mark attendance ({pending_attendance.length} class{pending_attendance.length === 1 ? '' : 'es'}) →
                            </Link>
                        )}
                        {portal_context.level_code === 'primary' && (
                            <Link href="/teacher/primary" className="btn-primary btn-sm">
                                Primary workspace →
                            </Link>
                        )}
                        {portal_context.can_record_nursery_observations && (<>
                            <Link href="/teacher/nursery" className="btn-primary btn-sm">
                                Nursery workspace →
                            </Link>
                            <Link href="/teacher/nursery-observations" className="btn-secondary btn-sm">
                                Record Nursery observations →
                            </Link>
                        </>)}
                    </div>

                    <section className="panel px-5 py-5">
                        <div className="mb-4 flex items-center justify-between gap-3">
                            <div>
                                <h3 className="panel-title">My Teaching Assignments</h3>
                                <p className="mt-1 text-xs text-slate-500">{current_session?.name ?? 'No current academic session'}</p>
                            </div>
                        </div>
                        {current_assignments.length ? (
                            <div className="space-y-5">
                                {assignmentGroups.map(group => (
                                    <div key={group.key}>
                                        <div className="mb-2 flex items-center justify-between gap-2">
                                            <h4 className="text-sm font-semibold text-slate-800">{group.name}</h4>
                                            <span className="text-xs text-slate-400">{group.items.length} assignment{group.items.length === 1 ? '' : 's'}</span>
                                        </div>
                                        <div className="overflow-x-auto">
                                            <table className="table">
                                                <thead><tr><th>Class</th><th>{group.code === 'nursery' ? 'Class responsibility' : group.code === 'primary' ? 'Teaching responsibility' : 'Role / Subject'}</th><th>Stream</th><th>Period</th></tr></thead>
                                                <tbody>
                                                    {group.items.map(item => (
                                                        <tr key={item.id}>
                                                            <td>{item.school_class?.name}{item.school_class?.section && item.school_class.section !== 'general' ? ' · ' + item.school_class.section : ''}</td>
                                                            <td>{item.assignment_type === 'class_teacher' ? 'Class Teacher' : item.subject?.name}</td>
                                                            <td>{item.stream?.name ?? 'Whole class'}</td>
                                                            <td>{item.term?.name ?? 'Full session'}</td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : <p className="text-sm text-slate-500">No session-specific allocations have been recorded yet. Older class allocations may still appear under My Classes; ask your Level Admin to record your current-session assignments.</p>}
                    </section>

                    {ops_home && ops_home.role !== 'none' && (
                        <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
                            {ops_home.subject_areas.length > 0 && (
                                <section className="panel px-5 py-5">
                                    <div className="flex flex-wrap items-center justify-between gap-2 mb-3">
                                        <h3 className="panel-title">Subject areas</h3>
                                        <span className="badge-blue text-xs capitalize">{ops_home.role} teacher</span>
                                    </div>
                                    <p className="text-xs text-slate-500 mb-3">
                                        My Subjects · Assigned Classes · Assessment Entry · Remarks · Submission Status
                                        {' '}· {ops_home.pending.subject_submissions} submission(s) pending
                                        {' '}· {ops_home.pending.missing_scores} score(s) missing
                                    </p>
                                    <div className="space-y-2">
                                        {ops_home.subject_areas.map(a => (
                                            <Link key={`${a.subject_id}-${a.class_id}-${a.stream_id ?? 'all'}`}
                                                href={a.entry_url}
                                                className="flex flex-wrap items-center justify-between gap-2 px-3 py-2 rounded-[10px] hover:bg-slate-50 text-sm">
                                                <span className="font-medium text-slate-800">
                                                    {a.subject_name} · {a.class_name}{a.stream_name ? ` · ${a.stream_name}` : ''}
                                                </span>
                                                <span className="text-slate-500 capitalize">
                                                    {a.entered}/{a.expected} entered · remarks {a.remarks_done} · {a.submission_status.replaceAll('_', ' ')}
                                                </span>
                                                {a.return_reason && <span className="w-full text-xs text-amber-700">Returned: {a.return_reason}</span>}
                                            </Link>
                                        ))}
                                    </div>
                                    {ops_home.approval_history.length > 0 && (
                                        <p className="mt-3 text-xs text-slate-500">
                                            Approval history: {ops_home.approval_history.slice(0, 4)
                                                .map(h => `${h.label} (${h.status.replaceAll('_', ' ')})`).join(' · ')}
                                        </p>
                                    )}
                                </section>
                            )}
                            {ops_home.class_areas.length > 0 && (
                                <section className="panel px-5 py-5">
                                    <div className="flex flex-wrap items-center justify-between gap-2 mb-3">
                                        <h3 className="panel-title">Class areas</h3>
                                        <Link href="/teacher/reporting" className="panel-link">Class Reporting →</Link>
                                    </div>
                                    <p className="text-xs text-slate-500 mb-3">
                                        My Class · Attendance · Submission Monitoring · General Remarks ·
                                        Behavioural/Psychomotor · Reporting Completion
                                        {' '}· {ops_home.pending.class_reporting} class report(s) in progress
                                    </p>
                                    <div className="space-y-2">
                                        {ops_home.class_areas.map(a => (
                                            <Link key={`${a.class_id}-${a.stream_id ?? 'all'}`} href={a.reporting_url}
                                                className="flex flex-wrap items-center justify-between gap-2 px-3 py-2 rounded-[10px] hover:bg-slate-50 text-sm">
                                                <span className="font-medium text-slate-800">
                                                    {a.class_name}{a.stream_name ? ` · ${a.stream_name}` : ''}
                                                </span>
                                                <span className="text-slate-500 capitalize">
                                                    {a.percent_complete ?? '—'}% marks · {a.pipeline_status.replaceAll('_', ' ')}
                                                </span>
                                                {a.return_reason && <span className="w-full text-xs text-amber-700">Returned: {a.return_reason}</span>}
                                            </Link>
                                        ))}
                                    </div>
                                    {ops_home.recent_activity.length > 0 && (
                                        <p className="mt-3 text-xs text-slate-500">
                                            Recent: {ops_home.recent_activity.slice(0, 3).map(r => r.label).join(' · ')}
                                        </p>
                                    )}
                                </section>
                            )}
                        </div>
                    )}

                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
                        {/* Pending attendance */}
                        <div className="panel px-5 py-5">
                            <div className="flex items-center justify-between mb-4">
                                <h3 className="panel-title">Attendance Pending Today</h3>
                                <Link href="/teacher/attendance" className="panel-link">
                                    Go to register →
                                </Link>
                            </div>
                            {!has_attendance_classes ? (
                                <p className="text-sm text-slate-500">
                                    Attendance is taken by class teachers — you have no class-teacher register today.
                                </p>
                            ) : pending_attendance?.length === 0 ? (
                                <div className="flex items-center gap-2 text-sm text-green-700">
                                    <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" />
                                    </svg>
                                    All classes marked for today.
                                </div>
                            ) : (
                                <div className="space-y-2">
                                    {pending_attendance.map(cls => (
                                        <Link
                                            key={cls.id}
                                            href={`/teacher/attendance?class_id=${cls.id}&date=${new Date().toISOString().split('T')[0]}`}
                                            className="flex items-center justify-between px-3 py-2 bg-amber-50 border border-amber-200 rounded-lg hover:bg-amber-100 transition-colors"
                                        >
                                            <span>
                                                <span className="block text-sm font-medium text-amber-800">{cls.name}</span>
                                                {cls.school_level?.name && <span className="block text-[11px] text-amber-700">{cls.school_level.name}</span>}
                                            </span>
                                            <span className="text-xs text-amber-600">Mark {['nursery', 'primary'].includes(cls.school_level?.code) ? 'pupil' : cls.school_level?.code === 'secondary' ? 'student' : 'learner'} attendance →</span>
                                        </Link>
                                    ))}
                                </div>
                            )}
                        </div>

                        {/* My classes */}
                        <div className="panel px-5 py-5">
                            <h3 className="panel-title mb-4">My Classes</h3>
                            {classes?.length === 0 ? (
                                <p className="text-sm text-slate-500">No classes assigned yet.</p>
                            ) : (
                                <div className="space-y-4">
                                    {classGroups.map(group => (
                                        <div key={group.key}>
                                            <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">{group.name}</p>
                                            <div className="space-y-2">
                                                {group.items.map(cls => (
                                                    <div key={cls.id} className="flex items-center justify-between gap-3 rounded-[10px] px-3 py-2">
                                                        <div>
                                                            <p className="text-sm font-medium text-slate-800">{cls.name}</p>
                                                            {cls.streams?.length > 0 && <p className="text-xs text-slate-400">{cls.streams.map(stream => stream.name).join(', ')}</p>}
                                                        </div>
                                                        {(cls.is_class_teacher ?? cls.pivot?.is_class_teacher) && <span className="badge-blue text-xs">Class Teacher</span>}
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </div>

                    {/* Recent sessions */}
                    {recent_sessions?.length > 0 && (
                        <div className="panel px-5 py-5">
                            <div className="flex items-center justify-between mb-4">
                                <h3 className="panel-title">Recent Assessment Sessions</h3>
                                <Link href="/teacher/results" className="panel-link">
                                    All sessions →
                                </Link>
                            </div>
                            <div className="space-y-2">
                                {recent_sessions.map(s => (
                                    <Link
                                        key={s.id}
                                        href="/teacher/results"
                                        className="flex items-center justify-between px-3 py-2 rounded-[10px] hover:bg-slate-50 transition-colors"
                                    >
                                        <div>
                                            <p className="text-sm font-medium text-slate-800">{s.name}</p>
                                            <p className="text-xs text-slate-400">{s.class?.name} · {s.term?.replace('_', ' ')} {s.year}</p>
                                        </div>
                                        <span className={s.is_published ? 'badge-green' : 'badge-gray'}>
                                            {s.is_published ? 'Published' : 'Draft'}
                                        </span>
                                    </Link>
                                ))}
                            </div>
                        </div>
                    )}

                    {metrics && (
                        <>
                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
                                <ActionCenter items={metrics.action_center} />
                                <section className="panel px-5 py-5">
                                    <h3 className="panel-title mb-3">My {learnerPlural} &amp; class lists</h3>
                                    <p className="text-sm text-slate-600 mb-3">
                                        {metrics.my_students.count} active {learnerPlural} across your classes
                                        {metrics.context?.term?.name ? ` · ${metrics.context.term.name}` : ''}
                                        {metrics.term_stage?.label ? ` · ${metrics.term_stage.label}` : ''}
                                    </p>
                                    <div className="space-y-2">
                                        {metrics.my_students.rosters.map(r => (
                                            <Link key={r.class_id} href={r.href}
                                                className="flex items-center justify-between px-3 py-2 rounded-[10px] hover:bg-slate-50 text-sm">
                                                <span className="font-medium text-slate-800">{r.class_name}</span>
                                                <span className="text-slate-500">{r.students} {learnerTerm}{r.students === 1 ? "" : "s"} · class list →</span>
                                            </Link>
                                        ))}
                                    </div>
                                </section>
                            </div>

                            {metrics.attendance_today?.length > 0 && (
                                <section className="panel px-5 py-5">
                                    <h3 className="panel-title mb-3">Today&apos;s attendance — my classes</h3>
                                    <div className="space-y-3">
                                        {metrics.attendance_today.map(row => (
                                            <div key={row.class_id}>
                                                <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                                                    <Link href={row.href} className="font-medium text-slate-800 hover:text-blue-700 hover:underline">{row.class_name}</Link>
                                                    <span className="text-slate-500">
                                                        {row.marked}/{row.roster} marked · {row.present} present · {row.absent} absent
                                                        {row.complete ? ' · complete' : ''}
                                                    </span>
                                                </div>
                                                <ProgressBar percent={row.percent} />
                                            </div>
                                        ))}
                                    </div>
                                </section>
                            )}

                            <section className="panel px-5 py-5">
                                <div className="flex flex-wrap items-center justify-between gap-2 mb-3">
                                    <h3 className="panel-title">{portal_context.level_code === "secondary" ? "Subject assessment progress — current term" : "Recorded assessment progress — current term"}</h3>
                                    <Link href="/teacher/results" className="panel-link">Enter / resume marks →</Link>
                                </div>
                                <p className="text-xs text-slate-500 mb-3">
                                    One recorded score per learner per exam session (no separate CA/exam split).
                                    Draft marks save as you go and can be resumed; submitting locks them for review.
                                    {' '}{metrics.assessment_totals.entered}/{metrics.assessment_totals.expected} entered
                                    · {metrics.assessment_totals.missing} missing.
                                </p>
                                {!metrics.assessments?.length && <p className="text-sm text-slate-500">No current-term exam sessions for your subjects yet.</p>}
                                <div className="space-y-3">
                                    {metrics.assessments?.map(row => (
                                        <div key={`${row.exam_session_id}-${row.subject_id}-${row.stream_id ?? 'all'}`}>
                                            <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                                                <Link href={row.href} className="font-medium text-slate-800 hover:text-blue-700 hover:underline">
                                                    {row.subject_name} · {row.class_name}
                                                </Link>
                                                <span className="text-slate-500">
                                                    {row.entered}/{row.expected} · {row.missing} missing · max {row.max_mark}
                                                    {' '}· <span className="capitalize">{row.is_published ? 'published' : row.submission_status}</span>
                                                </span>
                                            </div>
                                            <ProgressBar percent={row.percent_complete} />
                                            {row.missing_students?.length > 0 && (
                                                <p className="text-xs text-amber-700 mt-1">
                                                    Missing: {row.missing_students.slice(0, 6).map(m => m.name).join(', ')}
                                                    {row.missing_students.length > 6 ? ` and ${row.missing_students.length - 6} more` : ''}
                                                </p>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            </section>

                            {metrics.report_prep?.length > 0 && (
                                <section className="panel px-5 py-5">
                                    <div className="flex flex-wrap items-center justify-between gap-2 mb-3">
                                        <h3 className="panel-title">Report-card preparation</h3>
                                        <Link href="/teacher/report-cards" className="panel-link">Open workspace →</Link>
                                    </div>
                                    <div className="space-y-3">
                                        {metrics.report_prep.map(row => (
                                            <div key={`${row.exam_session_id}-${row.class_id}`}>
                                                <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                                                    <span className="font-medium text-slate-800">{row.class_name} · {row.exam_session_name}</span>
                                                    <span className="text-slate-500 capitalize">
                                                        {row.prep_status.replace('_', ' ')} · {row.missing_entries} mark(s) missing
                                                    </span>
                                                </div>
                                                <ProgressBar percent={row.percent_complete} />
                                            </div>
                                        ))}
                                    </div>
                                </section>
                            )}

                            {metrics.class_teacher_extras?.length > 0 && (
                                <section className="panel px-5 py-5">
                                    <h3 className="panel-title mb-3">Class teacher overview</h3>
                                    <div className="space-y-4">
                                        {metrics.class_teacher_extras.map(row => (
                                            <div key={row.class_id} className="border-b border-slate-100 pb-4 last:border-0 last:pb-0">
                                                <p className="font-medium text-slate-800 text-sm">
                                                    {row.class_name} · {row.students} {learnerTerm}{row.students === 1 ? "" : "s"} · register marked on {row.attendance_days_marked} day(s) this term
                                                </p>
                                                <p className="text-sm text-slate-600 mt-1">
                                                    Academic completeness: {row.academic_expected > 0
                                                        ? `${row.academic_entered}/${row.academic_expected} marks (${row.academic_percent}%) · ${row.academic_missing} missing`
                                                        : 'no exam sessions yet — no marks expected'}
                                                </p>
                                                {row.subject_submission_progress?.length > 0 && (
                                                    <p className="text-xs text-slate-500 mt-1">
                                                        Subjects: {row.subject_submission_progress.map(sp =>
                                                            `${sp.subject_name} ${sp.entered}/${sp.expected} (${sp.submission_status})`).join(' · ')}
                                                    </p>
                                                )}
                                                {row.repeated_absences?.length > 0 && (
                                                    <p className="text-sm text-red-700 mt-1">
                                                        Repeated absences (3+ in 30 days):{' '}
                                                        {row.repeated_absences.map(r => `${r.name} (${r.absences})`).join(', ')}
                                                    </p>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                </section>
                            )}

                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
                                <Deadlines items={metrics.deadlines} />
                                <Announcements items={metrics.announcements} />
                            </div>
                            <QuickActions actions={metrics.quick_actions} />
                        </>
                    )}
                </div>
            </AdminLayout>
        </>
    )
}
