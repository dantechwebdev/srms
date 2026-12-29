import { Head, Link, router, useForm } from '@inertiajs/react'
import { useMemo, useState } from 'react'
import AdminLayout from '../../../components/layout/AdminLayout'

const PROGRESS_LEVELS = [
    { value: 'emerging', label: 'Emerging' },
    { value: 'developing', label: 'Developing' },
    { value: 'secure', label: 'Secure' },
]
const SUMMARY_STATUS = {
    draft: { label: 'Draft — awaiting Nursery admin review', badge: 'badge-blue' },
    reviewed: { label: 'Reviewed — ready to publish', badge: 'badge-gold' },
    published: { label: 'Published to pupil portal', badge: 'badge-green' },
}

export default function NurseryObservations({ classes = [], students = [], observations = [], selected_class_id, observed_on_default, learning_areas = [], terms = [], selected_term_id, milestone_progress = [], term_summaries = [], rating_options = [], urls }) {
    const [editingId, setEditingId] = useState(null)
    const form = useForm({
        class_id: selected_class_id ?? '',
        student_id: '',
        observed_on: observed_on_default ?? '',
        learning_area: '',
        learning_area_id: '',
        observation: '',
        strengths: '',
        next_steps: '',
        private_notes: '',
        public_summary: '',
        rating: '',
    })

    const changeClass = (value) => {
        setEditingId(null)
        form.reset()
        form.setData('class_id', value)
        router.get(urls.index, { class_id: value }, { preserveState: true, preserveScroll: true })
    }
    const clearForm = () => {
        setEditingId(null)
        form.reset()
        form.setData('class_id', selected_class_id ?? '')
    }
    const startEditing = (item) => {
        setEditingId(item.id)
        form.setData({
            class_id: item.class_id,
            student_id: item.student_id,
            observed_on: item.observed_on?.slice(0, 10) ?? observed_on_default,
            learning_area: item.learning_area ?? '',
            learning_area_id: item.learning_area_id ?? '',
            observation: item.observation ?? '',
            strengths: item.strengths ?? '',
            next_steps: item.next_steps ?? '',
            private_notes: item.private_notes ?? '',
            public_summary: item.public_summary ?? '',
            rating: item.rating ?? '',
        })
    }
    const save = (event) => {
        event.preventDefault()
        const options = { preserveScroll: true, onSuccess: () => { setEditingId(null); form.reset('student_id', 'learning_area', 'learning_area_id', 'observation', 'strengths', 'next_steps', 'private_notes', 'public_summary', 'rating'); form.setData('class_id', selected_class_id ?? '') } }
        if (editingId) form.put(`/teacher/nursery-observations/${editingId}`, options)
        else form.post(urls.store, options)
    }

    // Milestone progress marking for one pupil in the selected term.
    const [progressPupilId, setProgressPupilId] = useState('')
    const [marks, setMarks] = useState({})
    const savedMarks = useMemo(() => {
        const map = {}
        milestone_progress.forEach(row => { map[`${row.student_id}:${row.milestone_id}`] = row.progress })
        return map
    }, [milestone_progress])
    const markFor = (milestoneId) =>
        marks[`${progressPupilId}:${milestoneId}`] ?? savedMarks[`${progressPupilId}:${milestoneId}`] ?? ''
    const saveProgress = () => {
        const payload = Object.entries(marks)
            .filter(([key, value]) => key.startsWith(`${progressPupilId}:`) && value)
            .map(([key, value]) => ({ milestone_id: Number(key.split(':')[1]), progress: value }))
        if (!progressPupilId || !payload.length) return
        router.post(urls.progress, {
            class_id: selected_class_id, student_id: progressPupilId,
            term_id: selected_term_id, marks: payload,
        }, { preserveScroll: true, onSuccess: () => setMarks({}) })
    }

    // Term-summary compilation.
    const [summaryPupilId, setSummaryPupilId] = useState('')
    const [teacherComment, setTeacherComment] = useState('')
    const compileSummary = () => {
        if (!summaryPupilId || !selected_term_id) return
        router.post(urls.compile, {
            class_id: selected_class_id, student_id: summaryPupilId,
            term_id: selected_term_id, teacher_comment: teacherComment,
        }, { preserveScroll: true, onSuccess: () => setTeacherComment('') })
    }
    const changeTerm = (value) => {
        setMarks({})
        router.get(urls.index, { class_id: selected_class_id, term_id: value }, { preserveState: true, preserveScroll: true })
    }
    const selectedTerm = terms.find(term => term.id === selected_term_id)

    return (
        <>
            <Head title="Nursery Learning Observations" />
            <AdminLayout title="Nursery Observations">
                <div className="mx-auto max-w-5xl space-y-5">
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <p className="eyebrow">Early years teaching workspace</p>
                            <h1 className="text-xl font-semibold text-slate-900">Learning observations</h1>
                            <p className="mt-1 max-w-2xl text-sm text-slate-500">Record what you notice in a pupil’s learning. Your full notes stay private; only a summary you publish is shown in the pupil portal.</p>
                        </div>
                        <Link href="/teacher/dashboard" className="panel-link">Back to dashboard</Link>
                    </div>

                    <section className="panel space-y-3 px-4 py-4 sm:px-5">
                        <label className="block text-sm font-medium text-slate-700" htmlFor="nursery-class">Nursery class</label>
                        <select id="nursery-class" value={selected_class_id ?? ''} onChange={event => changeClass(event.target.value)} className="input w-full sm:max-w-sm" disabled={!classes.length}>
                            {classes.map(cls => <option key={cls.id} value={cls.id}>{cls.name}</option>)}
                        </select>
                        {!classes.length && <p className="text-sm text-slate-500">No Nursery class is currently assigned to you as class teacher. Ask your Level Admin to check your class assignment.</p>}
                    </section>

                    {classes.length > 0 && (
                        <form onSubmit={save} className="panel space-y-4 px-4 py-4 sm:px-5">
                            <div>
                                <h2 className="panel-title">{editingId ? 'Revise observation' : 'New observation'}</h2>
                                <p className="mt-1 text-xs text-slate-500">Save privately first. Publishing is a separate action.</p>
                            </div>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <label className="block text-sm font-medium text-slate-700">Pupil
                                    <select value={form.data.student_id} onChange={e => form.setData('student_id', e.target.value)} className="input mt-1 w-full" required>
                                        <option value="">Choose a pupil</option>
                                        {students.map(pupil => <option key={pupil.id} value={pupil.id}>{pupil.first_name} {pupil.last_name} · {pupil.admission_number}</option>)}
                                    </select>
                                    {form.errors.student_id && <span className="mt-1 block text-xs text-red-600">{form.errors.student_id}</span>}
                                </label>
                                <label className="block text-sm font-medium text-slate-700">Date observed
                                    <input type="date" value={form.data.observed_on} max={observed_on_default} onChange={e => form.setData('observed_on', e.target.value)} className="input mt-1 w-full" required />
                                    {form.errors.observed_on && <span className="mt-1 block text-xs text-red-600">{form.errors.observed_on}</span>}
                                </label>
                            </div>
                            <label className="block text-sm font-medium text-slate-700">Learning area
                                {learning_areas.length ? (
                                    <select value={form.data.learning_area_id}
                                        onChange={e => { form.setData('learning_area_id', e.target.value); form.setData('learning_area', '') }}
                                        className="input mt-1 w-full" required>
                                        <option value="">Choose a learning area</option>
                                        {learning_areas.map(area => <option key={area.id} value={area.id}>{area.name}</option>)}
                                    </select>
                                ) : (
                                    <input value={form.data.learning_area} onChange={e => form.setData('learning_area', e.target.value)} placeholder="e.g. Communication and language" className="input mt-1 w-full" maxLength={100} required />
                                )}
                                {form.errors.learning_area && <span className="mt-1 block text-xs text-red-600">{form.errors.learning_area}</span>}
                                {form.errors.learning_area_id && <span className="mt-1 block text-xs text-red-600">{form.errors.learning_area_id}</span>}
                            </label>
                            <label className="block text-sm font-medium text-slate-700">What did you observe?
                                <textarea value={form.data.observation} onChange={e => form.setData('observation', e.target.value)} rows={3} maxLength={5000} className="input mt-1 w-full" placeholder="Describe the activity, what the pupil did, said or demonstrated." required />
                                {form.errors.observation && <span className="mt-1 block text-xs text-red-600">{form.errors.observation}</span>}
                            </label>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <label className="block text-sm font-medium text-slate-700">Strengths noticed
                                    <textarea value={form.data.strengths} onChange={e => form.setData('strengths', e.target.value)} rows={2} className="input mt-1 w-full" />
                                </label>
                                <label className="block text-sm font-medium text-slate-700">Suggested next steps
                                    <textarea value={form.data.next_steps} onChange={e => form.setData('next_steps', e.target.value)} rows={2} className="input mt-1 w-full" />
                                </label>
                            </div>
                            <label className="block text-sm font-medium text-slate-700">Private teacher notes
                                <textarea value={form.data.private_notes} onChange={e => form.setData('private_notes', e.target.value)} rows={2} className="input mt-1 w-full" placeholder="Visible only in the teacher workspace." />
                            </label>
                            {!!rating_options.length && (
                                <label className="block text-sm font-medium text-slate-700">Developmental rating
                                    <select value={form.data.rating} onChange={e => form.setData('rating', e.target.value)} className="input mt-1 w-full">
                                        <option value="">No rating</option>
                                        {rating_options.map(r => <option key={r.code} value={r.code}>{r.label}</option>)}
                                    </select>
                                </label>
                            )}
                            <label className="block text-sm font-medium text-slate-700">Pupil-facing summary
                                <textarea value={form.data.public_summary} onChange={e => form.setData('public_summary', e.target.value)} rows={2} className="input mt-1 w-full" placeholder="Write a clear, encouraging summary suitable for the pupil portal." />
                            </label>
                            <div className="flex flex-wrap items-center gap-3">
                                <button type="submit" disabled={form.processing} className="btn-primary">{form.processing ? 'Saving…' : editingId ? 'Save revision as private draft' : 'Save private draft'}</button>
                                <button type="button" onClick={clearForm} className="btn-secondary">{editingId ? 'Cancel revision' : 'Clear form'}</button>
                            </div>
                        </form>
                    )}

                    <section className="panel px-4 py-4 sm:px-5">
                        <div className="mb-3">
                            <h2 className="panel-title">Recent observations</h2>
                            <p className="mt-1 text-xs text-slate-500">Only your own records for this assigned class are listed here.</p>
                        </div>
                        {!observations.length ? <p className="text-sm text-slate-500">No observations recorded for this class yet.</p> : (
                            <div className="space-y-3">
                                {observations.map(item => (
                                    <article key={item.id} className="rounded-xl border border-slate-200 p-3 sm:p-4">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div>
                                                <p className="font-medium text-slate-900">{item.student?.first_name} {item.student?.last_name}</p>
                                                <p className="text-xs text-slate-500">{item.learning_area} · {item.observed_on?.slice(0, 10)}{item.rating ? ` · ${item.rating}` : ''}</p>
                                            </div>
                                            <span className={item.status === 'published' ? 'badge-green' : 'badge-blue'}>{item.status === 'published' ? 'Published' : 'Private draft'}</span>
                                        </div>
                                        <p className="mt-3 whitespace-pre-wrap text-sm text-slate-700">{item.observation}</p>
                                        {item.private_notes && <p className="mt-2 rounded-lg bg-amber-50 p-2 text-xs text-amber-900"><strong>Private:</strong> {item.private_notes}</p>}
                                        <div className="mt-3 flex flex-wrap gap-2">
                                            <button type="button" onClick={() => startEditing(item)} className="btn-secondary btn-sm">Edit / revise</button>
                                            {item.status !== 'published' && item.public_summary?.trim() && (
                                                <button type="button" onClick={() => router.post(`/teacher/nursery-observations/${item.id}/publish`, { public_summary: item.public_summary }, { preserveScroll: true })} className="btn-primary btn-sm">Publish pupil summary</button>
                                            )}
                                        </div>
                                        {item.status === 'published' && <p className="mt-2 text-xs text-green-700">Pupil-facing summary is published.</p>}
                                    </article>
                                ))}
                            </div>
                        )}
                    </section>

                    {classes.length > 0 && (
                        <section className="panel space-y-4 px-4 py-4 sm:px-5">
                            <div>
                                <h2 className="panel-title">Milestone progress</h2>
                                <p className="mt-1 text-xs text-slate-500">Mark each pupil against the Nursery milestones for the selected term. Marks stay private until a compiled term summary is reviewed and published.</p>
                            </div>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <label className="block text-sm font-medium text-slate-700">Term
                                    <select value={selected_term_id ?? ''} onChange={e => changeTerm(e.target.value)} className="input mt-1 w-full" disabled={!terms.length}>
                                        {terms.map(term => (
                                            <option key={term.id} value={term.id}>
                                                {term.academic_session?.name} · {term.name}{term.is_current ? ' (current)' : ''}
                                            </option>
                                        ))}
                                    </select>
                                    {!terms.length && <span className="mt-1 block text-xs text-slate-500">No Nursery terms yet — ask your Nursery administrator to check the module calendar.</span>}
                                </label>
                                <label className="block text-sm font-medium text-slate-700">Pupil
                                    <select value={progressPupilId} onChange={e => setProgressPupilId(e.target.value)} className="input mt-1 w-full">
                                        <option value="">Choose a pupil</option>
                                        {students.map(pupil => <option key={pupil.id} value={pupil.id}>{pupil.first_name} {pupil.last_name} · {pupil.admission_number}</option>)}
                                    </select>
                                </label>
                            </div>
                            {progressPupilId && selectedTerm && (
                                <>
                                    {learning_areas.filter(area => (area.milestones ?? []).length).map(area => (
                                        <div key={area.id}>
                                            <p className="text-sm font-semibold text-slate-800">{area.name}</p>
                                            <ul className="mt-2 space-y-2">
                                                {area.milestones.map(milestone => (
                                                    <li key={milestone.id} className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2">
                                                        <span className="text-sm text-slate-700">{milestone.statement}</span>
                                                        <span className="flex gap-1" role="group" aria-label={`Progress for: ${milestone.statement}`}>
                                                            {PROGRESS_LEVELS.map(level => (
                                                                <button key={level.value} type="button"
                                                                    onClick={() => setMarks(m => ({ ...m, [`${progressPupilId}:${milestone.id}`]: level.value }))}
                                                                    className={markFor(milestone.id) === level.value ? 'btn-primary btn-sm' : 'btn-secondary btn-sm'}
                                                                    aria-pressed={markFor(milestone.id) === level.value}>
                                                                    {level.label}
                                                                </button>
                                                            ))}
                                                        </span>
                                                    </li>
                                                ))}
                                            </ul>
                                        </div>
                                    ))}
                                    {!learning_areas.some(area => (area.milestones ?? []).length) && (
                                        <p className="text-sm text-slate-500">No milestones have been set up yet. Your Nursery administrator manages them under Nursery Framework.</p>
                                    )}
                                    <button type="button" onClick={saveProgress} className="btn-primary">Save milestone progress</button>
                                </>
                            )}
                        </section>
                    )}

                    {classes.length > 0 && (
                        <section className="panel space-y-4 px-4 py-4 sm:px-5">
                            <div>
                                <h2 className="panel-title">Term summaries</h2>
                                <p className="mt-1 text-xs text-slate-500">
                                    Compile a pupil’s {selectedTerm ? `${selectedTerm.academic_session?.name ?? ''} ${selectedTerm.name}` : 'term'} summary from published
                                    observations and milestone progress. A Nursery administrator reviews it before it appears in the pupil portal.
                                </p>
                            </div>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <label className="block text-sm font-medium text-slate-700">Pupil
                                    <select value={summaryPupilId} onChange={e => setSummaryPupilId(e.target.value)} className="input mt-1 w-full">
                                        <option value="">Choose a pupil</option>
                                        {students.map(pupil => <option key={pupil.id} value={pupil.id}>{pupil.first_name} {pupil.last_name} · {pupil.admission_number}</option>)}
                                    </select>
                                </label>
                                <label className="block text-sm font-medium text-slate-700">Teacher comment (shown in pupil portal once published)
                                    <textarea value={teacherComment} onChange={e => setTeacherComment(e.target.value)} rows={2} maxLength={3000} className="input mt-1 w-full" placeholder="A short encouraging comment for this term." />
                                </label>
                            </div>
                            <button type="button" onClick={compileSummary} disabled={!summaryPupilId || !selected_term_id} className="btn-primary">
                                Compile term summary for review
                            </button>
                            {!!term_summaries.length && (
                                <div className="space-y-2">
                                    {term_summaries.map(summary => (
                                        <article key={summary.id} className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 p-3">
                                            <div>
                                                <p className="text-sm font-medium text-slate-900">{summary.student?.first_name} {summary.student?.last_name}</p>
                                                <p className="text-xs text-slate-500">
                                                    {summary.term?.academic_session?.name} · {summary.term?.name} · {summary.snapshot?.observation_count ?? 0} observation(s) · {summary.snapshot?.milestone_count ?? 0} milestone mark(s)
                                                </p>
                                            </div>
                                            <span className={SUMMARY_STATUS[summary.status]?.badge ?? 'badge-gray'}>{SUMMARY_STATUS[summary.status]?.label ?? summary.status}</span>
                                        </article>
                                    ))}
                                </div>
                            )}
                        </section>
                    )}
                </div>
            </AdminLayout>
        </>
    )
}
