import { Head, Link, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../../components/layout/AdminLayout'

export default function NurseryObservations({ classes = [], students = [], observations = [], selected_class_id, observed_on_default, urls }) {
    const [editingId, setEditingId] = useState(null)
    const form = useForm({
        class_id: selected_class_id ?? '',
        student_id: '',
        observed_on: observed_on_default ?? '',
        learning_area: '',
        observation: '',
        strengths: '',
        next_steps: '',
        private_notes: '',
        public_summary: '',
    })

    const changeClass = (value) => {
        form.setData('class_id', value)
        form.setData('student_id', '')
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
            observation: item.observation ?? '',
            strengths: item.strengths ?? '',
            next_steps: item.next_steps ?? '',
            private_notes: item.private_notes ?? '',
            public_summary: item.public_summary ?? '',
        })
    }
    const save = (event) => {
        event.preventDefault()
        const options = { preserveScroll: true, onSuccess: () => { setEditingId(null); form.reset('student_id', 'learning_area', 'observation', 'strengths', 'next_steps', 'private_notes', 'public_summary'); form.setData('class_id', selected_class_id ?? '') } }
        if (editingId) form.put(`/teacher/nursery-observations/${editingId}`, options)
        else form.post(urls.store, options)
    }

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
                        <select id="nursery-class" value={selected_class_id ?? ''} onChange={event => changeClass(event.target.value)} className="form-select w-full sm:max-w-sm" disabled={!classes.length}>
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
                                    <select value={form.data.student_id} onChange={e => form.setData('student_id', e.target.value)} className="form-select mt-1 w-full" required>
                                        <option value="">Choose a pupil</option>
                                        {students.map(pupil => <option key={pupil.id} value={pupil.id}>{pupil.first_name} {pupil.last_name} · {pupil.admission_number}</option>)}
                                    </select>
                                    {form.errors.student_id && <span className="mt-1 block text-xs text-red-600">{form.errors.student_id}</span>}
                                </label>
                                <label className="block text-sm font-medium text-slate-700">Date observed
                                    <input type="date" value={form.data.observed_on} max={observed_on_default} onChange={e => form.setData('observed_on', e.target.value)} className="form-input mt-1 w-full" required />
                                    {form.errors.observed_on && <span className="mt-1 block text-xs text-red-600">{form.errors.observed_on}</span>}
                                </label>
                            </div>
                            <label className="block text-sm font-medium text-slate-700">Learning area
                                <input value={form.data.learning_area} onChange={e => form.setData('learning_area', e.target.value)} placeholder="e.g. Communication and language" className="form-input mt-1 w-full" maxLength={100} required />
                                {form.errors.learning_area && <span className="mt-1 block text-xs text-red-600">{form.errors.learning_area}</span>}
                            </label>
                            <label className="block text-sm font-medium text-slate-700">What did you observe?
                                <textarea value={form.data.observation} onChange={e => form.setData('observation', e.target.value)} rows={3} maxLength={5000} className="form-input mt-1 w-full" placeholder="Describe the activity, what the pupil did, said or demonstrated." required />
                                {form.errors.observation && <span className="mt-1 block text-xs text-red-600">{form.errors.observation}</span>}
                            </label>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <label className="block text-sm font-medium text-slate-700">Strengths noticed
                                    <textarea value={form.data.strengths} onChange={e => form.setData('strengths', e.target.value)} rows={2} className="form-input mt-1 w-full" />
                                </label>
                                <label className="block text-sm font-medium text-slate-700">Suggested next steps
                                    <textarea value={form.data.next_steps} onChange={e => form.setData('next_steps', e.target.value)} rows={2} className="form-input mt-1 w-full" />
                                </label>
                            </div>
                            <label className="block text-sm font-medium text-slate-700">Private teacher notes
                                <textarea value={form.data.private_notes} onChange={e => form.setData('private_notes', e.target.value)} rows={2} className="form-input mt-1 w-full" placeholder="Visible only in the teacher workspace." />
                            </label>
                            <label className="block text-sm font-medium text-slate-700">Pupil-facing summary
                                <textarea value={form.data.public_summary} onChange={e => form.setData('public_summary', e.target.value)} rows={2} className="form-input mt-1 w-full" placeholder="Write a clear, encouraging summary suitable for the pupil portal." />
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
                                                <p className="text-xs text-slate-500">{item.learning_area} · {item.observed_on?.slice(0, 10)}</p>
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
                </div>
            </AdminLayout>
        </>
    )
}
