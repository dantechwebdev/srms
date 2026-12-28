import { Head, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../../components/layout/AdminLayout'
import { ProgressBar } from '../../../components/dashboard/MetricSections'
import { useLearnerTerms } from '../../../hooks/useLabels'

function PrepCard({ row }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const [comment, setComment] = useState(row.class_teacher_comment ?? '')
    const submitted = row.prep_status === 'submitted'
    const payload = {
        exam_session_id: row.exam_session_id,
        class_id: row.class_id,
        class_teacher_comment: comment,
    }

    return (
        <section className="card p-5">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="font-semibold text-slate-800">{row.class_name} · {row.exam_session_name}</h3>
                <span className={submitted ? 'badge-green text-xs' : row.prep_status === 'returned' ? 'badge-red text-xs' : 'badge-gray text-xs'}>
                    {row.prep_status.replace('_', ' ')}
                </span>
            </div>
            <div className="mt-3">
                <ProgressBar percent={row.percent_complete}
                    label={`${row.entered_entries}/${row.expected_entries} marks entered · ${row.missing_entries} missing · ${row.students} ${learnerTerm}(s) × ${row.subjects} subject(s)`} />
            </div>
            {row.subject_rows?.length > 0 && (
                <p className="text-xs text-slate-500 mt-2">
                    {row.subject_rows.map(sp => `${sp.subject_name} ${sp.entered}/${sp.expected} (${sp.submission_status})`).join(' · ')}
                </p>
            )}
            <p className="text-xs text-slate-500 mt-2">
                Report cards: {row.report_cards_total} generated
                {Object.keys(row.report_card_states ?? {}).length > 0
                    ? ` (${Object.entries(row.report_card_states).map(([s, c]) => `${s} ${c}`).join(', ')})`
                    : ' — generation/publication stays with your module administrator.'}
            </p>
            {row.return_reason && <p className="text-sm text-red-700 mt-2">Returned: {row.return_reason}</p>}

            <label className="label mt-4" htmlFor={`comment-${row.exam_session_id}-${row.class_id}`}>
                Class teacher comment (for your Level Admin&apos;s review)
            </label>
            <textarea id={`comment-${row.exam_session_id}-${row.class_id}`} className="input" rows={3}
                value={comment} disabled={submitted}
                onChange={e => setComment(e.target.value)}
                placeholder={`Overall class performance, concerns, ${learnerTerms} needing follow-up…`} />
            {submitted ? (
                <p className="text-sm text-slate-500 mt-3">
                    Submitted — locked. It cannot be edited until your Level Admin returns it.
                </p>
            ) : (
                <div className="flex flex-wrap gap-2 mt-3">
                    <button type="button" className="btn-secondary text-sm"
                        onClick={() => router.post('/teacher/report-cards/draft', payload, { preserveScroll: true })}>
                        Save draft
                    </button>
                    <button type="button" className="btn-primary text-sm"
                        disabled={row.missing_entries > 0}
                        title={row.missing_entries > 0 ? `${row.missing_entries} mark(s) still missing` : 'Submit preparation'}
                        onClick={() => router.post('/teacher/report-cards/submit', payload, { preserveScroll: true })}>
                        Submit preparation
                    </button>
                </div>
            )}
        </section>
    )
}

function RaiseIssue({ classes }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const { data, setData, post, processing, errors, reset } = useForm({
        class_id: classes[0]?.id ?? '',
        category: 'general',
        title: '',
        description: '',
    })

    if (!classes.length) {
        return (
            <section className="card p-5" id="raise-issue">
                <h3 className="font-semibold text-slate-800 mb-2">Raise an issue</h3>
                <p className="text-sm text-slate-500">Only class teachers can raise class issues, and you are not class teacher of any class yet.</p>
            </section>
        )
    }

    return (
        <section className="card p-5" id="raise-issue">
            <h3 className="font-semibold text-slate-800 mb-1">Raise an issue to your Level Admin</h3>
            <p className="text-xs text-slate-500 mb-4">For attendance, academics, facilities, {learnerTerm} welfare or resources in your class.</p>
            <form className="space-y-3" onSubmit={e => {
                e.preventDefault()
                post('/teacher/issues', { preserveScroll: true, onSuccess: () => reset('title', 'description') })
            }}>
                <div className="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label className="label" htmlFor="issue-class">Class</label>
                        <select id="issue-class" className="input" value={data.class_id}
                            onChange={e => setData('class_id', e.target.value)}>
                            {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                        </select>
                        {errors.class_id && <p className="text-sm text-red-700 mt-1">{errors.class_id}</p>}
                    </div>
                    <div>
                        <label className="label" htmlFor="issue-category">Category</label>
                        <select id="issue-category" className="input" value={data.category}
                            onChange={e => setData('category', e.target.value)}>
                            <option value="general">General</option>
                            <option value="attendance">Attendance</option>
                            <option value="academics">Academics</option>
                            <option value="facilities">Facilities</option>
                            <option value="student_welfare">{learnerLabel} welfare</option>
                            <option value="resources">Resources</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label className="label" htmlFor="issue-title">Title</label>
                    <input id="issue-title" className="input" value={data.title}
                        onChange={e => setData('title', e.target.value)} required maxLength={200} />
                    {errors.title && <p className="text-sm text-red-700 mt-1">{errors.title}</p>}
                </div>
                <div>
                    <label className="label" htmlFor="issue-description">Details</label>
                    <textarea id="issue-description" className="input" rows={3} value={data.description}
                        onChange={e => setData('description', e.target.value)} required />
                    {errors.description && <p className="text-sm text-red-700 mt-1">{errors.description}</p>}
                </div>
                <button type="submit" disabled={processing} className="btn-primary text-sm">
                    {processing ? 'Sending…' : 'Raise issue'}
                </button>
            </form>
        </section>
    )
}

export default function TeacherReportCards({ prep = [], class_teacher_classes = [], issues = [], corrections = [], context }) {
    return (
        <>
            <Head title="Report-Card Preparation" />
            <AdminLayout title="Report-Card Preparation">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Report-Card Preparation</h2>
                            <p className="page-subtitle">
                                {context?.session?.name ?? ''}{context?.term?.name ? ` · ${context.term.name}` : ''}
                                {' '}Completeness, your class-teacher comment, and submission tracking for
                                classes you are class teacher of. Submitted preparations are locked until returned.
                            </p>
                        </div>
                    </div>

                    {!prep.length && (
                        <div className="card p-6 text-sm text-slate-600">
                            No current-term exam sessions for your class-teacher classes yet. When an exam
                            session is created for your class, its preparation workspace appears here.
                        </div>
                    )}
                    {prep.map(row => <PrepCard key={`${row.exam_session_id}-${row.class_id}`} row={row} />)}

                    <RaiseIssue classes={class_teacher_classes} />

                    <section className="card p-5">
                        <h3 className="font-semibold text-slate-800 mb-3">My raised issues</h3>
                        {!issues.length && <p className="text-sm text-slate-500">No issues raised yet.</p>}
                        <ul className="space-y-2 text-sm">
                            {issues.map(i => (
                                <li key={i.id} className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2 last:border-0">
                                    <span className="text-slate-700">
                                        {i.title} · {i.school_class?.name} · {i.category}
                                        {i.resolution_note ? <span className="block text-xs text-slate-400">{i.resolution_note}</span> : null}
                                    </span>
                                    <span className={i.status === 'resolved' ? 'badge-green text-xs' : 'badge-gray text-xs'}>{i.status}</span>
                                </li>
                            ))}
                        </ul>
                    </section>

                    {corrections.length > 0 && (
                        <section className="card p-5">
                            <h3 className="font-semibold text-slate-800 mb-3">My attendance correction requests</h3>
                            <ul className="space-y-2 text-sm">
                                {corrections.map(c => (
                                    <li key={c.id} className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2 last:border-0">
                                        <span className="text-slate-700">{c.student} · {c.class_name} · {c.date} · {c.original_status} → {c.new_status}</span>
                                        <span className="badge-gray text-xs">{c.status}</span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}
                </div>
            </AdminLayout>
        </>
    )
}
