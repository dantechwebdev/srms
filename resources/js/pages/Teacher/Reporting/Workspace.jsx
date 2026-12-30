import { Head, Link, router, useForm, usePage } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../../components/layout/AdminLayout'

const stageLabel = s => (s ?? 'draft').replaceAll('_', ' ')

/**
 * Class Reporting Workspace: completeness per learner/class, general
 * remarks, behavioural/psychomotor ratings, subject-submission
 * monitoring and class submission into the unified pipeline.
 */
export default function ReportingWorkspace({
    classes = [], class_id, stream_id, streams = [], sessions = [],
    exam_session_id, completeness, general_remarks = {},
    behaviour_ratings = {}, categories = [], rating_options = [],
    suggestions = [], pipeline,
}) {
    const { errors } = usePage().props
    const [remarks, setRemarks] = useState(general_remarks)
    const [ratings, setRatings] = useState(behaviour_ratings)
    const scope = { exam_session_id, class_id, stream_id: stream_id ?? null }
    const locked = ['class_submitted', 'admin_review', 'approved', 'stamped', 'published', 'archived']
        .includes(pipeline?.status)
    const post = (url, data) => router.post(url, { ...scope, ...data }, { preserveScroll: true })
    const optionsFor = domain => rating_options.filter(o => o.domain === domain)

    return (
        <>
            <Head title="Class Reporting" />
            <AdminLayout title="Class Reporting Workspace">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <p className="eyebrow">Report Card Studio</p>
                            <h2 className="page-title">Class Reporting</h2>
                            <p className="page-subtitle">
                                Completeness, general remarks, behavioural ratings and class submission.
                                Subject remarks are written by subject teachers in the gradebook.
                            </p>
                        </div>
                        {pipeline && (
                            <span className="badge-blue capitalize">{stageLabel(pipeline.status)}</span>
                        )}
                    </div>

                    {errors?.pipeline && (
                        <div role="alert" className="px-4 py-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-800">
                            {errors.pipeline}
                        </div>
                    )}
                    {pipeline?.status === 'returned_for_correction' && pipeline.return_reason && (
                        <div role="status" className="px-4 py-3 bg-amber-50 border border-amber-200 rounded-lg text-sm text-amber-800">
                            Returned for correction: {pipeline.return_reason}
                        </div>
                    )}

                    {!classes.length && (
                        <section className="panel px-5 py-5">
                            <p className="text-sm text-slate-600">
                                Class reporting belongs to class teachers. You have no class-teacher
                                placement; subject work is under <Link className="panel-link" href="/teacher/results">Results Entry</Link>.
                            </p>
                        </section>
                    )}

                    {classes.length > 0 && (
                        <section className="panel px-5 py-4">
                            <div className="flex flex-wrap gap-3">
                                <label className="text-sm">Class
                                    <select className="input mt-1 block min-h-11" value={class_id ?? ''}
                                        onChange={e => router.get('/teacher/reporting', { class_id: e.target.value })}>
                                        {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                                    </select>
                                </label>
                                {streams.length > 0 && (
                                    <label className="text-sm">Stream / arm
                                        <select className="input mt-1 block min-h-11" value={stream_id ?? ''}
                                            onChange={e => router.get('/teacher/reporting', {
                                                class_id, stream_id: e.target.value || undefined, exam_session_id,
                                            })}>
                                            <option value="">Whole class</option>
                                            {streams.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
                                        </select>
                                    </label>
                                )}
                                <label className="text-sm">Exam session
                                    <select className="input mt-1 block min-h-11" value={exam_session_id ?? ''}
                                        onChange={e => router.get('/teacher/reporting', {
                                            class_id, stream_id: stream_id ?? undefined,
                                            exam_session_id: e.target.value,
                                        })}>
                                        {sessions.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
                                    </select>
                                </label>
                            </div>
                            {!sessions.length && (
                                <p className="mt-3 text-sm text-slate-500">No exam session for this class yet — ask your administrator to create one.</p>
                            )}
                        </section>
                    )}

                    {completeness && (
                        <>
                            <section className="panel px-5 py-5">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h3 className="panel-title">Reporting completeness</h3>
                                    <span className="text-sm text-slate-500">
                                        {completeness.summary.learners} learners · subjects submitted{' '}
                                        {completeness.summary.subjects_submitted}/{completeness.summary.subjects_total} ·{' '}
                                        general remarks {completeness.summary.general_remarks_done}/{completeness.summary.learners}
                                    </span>
                                </div>
                                {completeness.blockers.length > 0 ? (
                                    <ul className="mt-3 space-y-1 text-sm text-amber-800">
                                        {completeness.blockers.map(b => <li key={b}>• {b}</li>)}
                                    </ul>
                                ) : (
                                    <p className="mt-3 text-sm text-green-700">All mandatory reporting is complete — ready to submit.</p>
                                )}
                                <div className="mt-4 flex flex-wrap gap-2">
                                    {completeness.subject_rows.map(s => (
                                        <span key={s.subject_id} className={s.submitted ? 'badge-green' : 'badge-gray'}>
                                            {s.subject_name}: {stageLabel(s.submission_status)}
                                        </span>
                                    ))}
                                </div>
                                <div className="mt-4 overflow-x-auto">
                                    <table className="table">
                                        <thead><tr>
                                            <th>Learner</th><th>Missing scores</th><th>Missing subject remarks</th>
                                            <th>General remark</th><th>Behavioural</th><th>Attendance days</th>
                                        </tr></thead>
                                        <tbody>
                                            {completeness.students.map(s => (
                                                <tr key={s.student_id}>
                                                    <td><span className="font-medium text-slate-800">{s.name}</span>
                                                        <span className="block text-xs text-slate-400 font-mono">{s.admission_number}</span></td>
                                                    <td className="text-sm">{s.missing_scores.join(', ') || '—'}</td>
                                                    <td className="text-sm">{s.missing_subject_remarks.join(', ') || '—'}</td>
                                                    <td>{s.general_remark ? 'Done' : 'Missing'}</td>
                                                    <td>{s.behaviour_done}/{s.behaviour_expected}</td>
                                                    <td>{s.attendance_days}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </section>

                            <section className="panel px-5 py-5">
                                <h3 className="panel-title mb-1">General remarks &amp; behavioural ratings</h3>
                                <p className="text-xs text-slate-500 mb-4">
                                    Drafts save and can be resumed. Suggestions are configured by your administrator.
                                </p>
                                <div className="space-y-4">
                                    {completeness.students.map(s => (
                                        <div key={s.student_id} className="border-b border-slate-100 pb-4 last:border-0">
                                            <p className="font-medium text-slate-800 text-sm">{s.name}</p>
                                            <div className="mt-2 flex flex-wrap gap-2">
                                                <input className="input flex-1 min-w-56 text-sm" disabled={locked}
                                                    aria-label={`General remark for ${s.name}`}
                                                    list="general-remark-suggestions"
                                                    placeholder="General remark"
                                                    value={remarks[s.student_id] ?? ''}
                                                    onChange={e => setRemarks({ ...remarks, [s.student_id]: e.target.value })} />
                                            </div>
                                            {categories.length > 0 && (
                                                <div className="mt-2 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                                                    {categories.map(c => (
                                                        <label key={c.id} className="text-xs text-slate-600">
                                                            {c.name} <span className="text-slate-400">({c.domain})</span>
                                                            <select className="input mt-1 block w-full min-h-11 text-sm" disabled={locked}
                                                                aria-label={`${c.name} rating for ${s.name}`}
                                                                value={ratings[s.student_id]?.[c.id] ?? ''}
                                                                onChange={e => setRatings({
                                                                    ...ratings,
                                                                    [s.student_id]: { ...(ratings[s.student_id] ?? {}), [c.id]: e.target.value },
                                                                })}>
                                                                <option value="">Not rated</option>
                                                                {optionsFor(c.domain).map(o => (
                                                                    <option key={o.id} value={o.value}>{o.label}</option>
                                                                ))}
                                                            </select>
                                                        </label>
                                                    ))}
                                                </div>
                                            )}
                                        </div>
                                    ))}
                                </div>
                                <datalist id="general-remark-suggestions">
                                    {suggestions.map(s => <option key={s.id} value={s.text} />)}
                                </datalist>
                                <div className="mt-4 flex flex-wrap gap-2">
                                    <button className="btn-secondary" disabled={locked}
                                        onClick={() => post('/teacher/reporting/general-remarks', { remarks })}>
                                        Save general remarks draft
                                    </button>
                                    <button className="btn-secondary" disabled={locked}
                                        onClick={() => post('/teacher/reporting/behaviour-ratings', { ratings })}>
                                        Save behavioural ratings draft
                                    </button>
                                    <button className="btn-primary" disabled={locked || !completeness.ready}
                                        title={!completeness.ready ? completeness.blockers.join(' ') : undefined}
                                        onClick={() => post('/teacher/reporting/transition', { to: 'class_submitted' })}>
                                        Submit class reporting
                                    </button>
                                </div>
                                {!completeness.ready && (
                                    <p className="mt-2 text-xs text-slate-500">
                                        Submission is blocked until the mandatory items above are complete.
                                    </p>
                                )}
                            </section>

                            {pipeline?.events?.length > 0 && (
                                <section className="panel px-5 py-5">
                                    <h3 className="panel-title mb-3">Approval history</h3>
                                    <ul className="space-y-1 text-sm text-slate-600">
                                        {pipeline.events.map((e, i) => (
                                            <li key={i} className="capitalize">
                                                {stageLabel(e.from)} → {stageLabel(e.to)}
                                                {e.actor ? ` · ${e.actor}` : ''}{e.at ? ` · ${e.at}` : ''}
                                                {e.reason ? ` · ${e.reason}` : ''}
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                            )}
                        </>
                    )}
                </div>
            </AdminLayout>
        </>
    )
}
