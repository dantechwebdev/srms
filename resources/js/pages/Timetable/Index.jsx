import { Head, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import WeeklyGrid from '../../components/timetable/WeeklyGrid'
import { useLabels } from '../../hooks/useLabels'

export default function TimetableIndex({ classes, subjects, teachers, periods, terms, filters, schedule }) {
    const labels = useLabels()
    const [classId, setClassId]   = useState(filters.classId ?? '')
    const [streamId, setStreamId] = useState(filters.streamId ?? '')
    const [termId, setTermId]     = useState(filters.termId ?? '')
    const [editing, setEditing]   = useState(null) // { day, period } or an existing entry

    const selectedClass = classes.find(c => c.id === Number(classId))

    const load = (overrides = {}) => {
        router.get('/admin/timetable', {
            class_id: overrides.classId ?? classId,
            stream_id: overrides.streamId ?? streamId,
            term_id: overrides.termId ?? termId,
        }, { preserveState: true })
    }

    const { data, setData, post, put, processing, errors, reset } = useForm({
        class_id: '', stream_id: '', subject_id: '', teacher_id: '', period_id: '', term_id: '', weekday: 1, room: '',
    })

    const openCreate = (day, period) => {
        setEditing({ day, period })
        reset()
        setData({ class_id: classId, stream_id: streamId, subject_id: '', teacher_id: '', period_id: period.id, term_id: termId, weekday: day, room: '' })
    }

    const openEdit = (entry) => {
        setEditing(entry)
        setData({
            class_id: classId, stream_id: streamId, subject_id: entry.subject.id, teacher_id: entry.teacher.id,
            period_id: entry.period.id, term_id: termId, weekday: entry.weekday, room: entry.room ?? '',
        })
    }

    const submit = (e) => {
        e.preventDefault()
        const onSuccess = () => setEditing(null)
        if (editing?.id) put(`/admin/timetable/${editing.id}`, { onSuccess })
        else post('/admin/timetable', { onSuccess })
    }

    const remove = (entry) => {
        if (confirm('Remove this timetable entry?')) router.delete(`/admin/timetable/${entry.id}`, { preserveScroll: true })
    }

    return (
        <>
            <Head title="Timetable" />
            <AdminLayout title="Timetable">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Timetable</h2>
                            <p className="page-subtitle">Click an empty slot to schedule it, or an existing entry to edit it.</p>
                        </div>
                    </div>

                    <div className="card p-4 flex flex-wrap gap-3 items-end">
                        <div className="flex-1 min-w-36">
                            <label className="label">{labels.class}</label>
                            <select className="input" value={classId} onChange={e => { setClassId(e.target.value); setStreamId(''); load({ classId: e.target.value, streamId: '' }) }}>
                                <option value="">Select…</option>
                                {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </select>
                        </div>
                        {selectedClass?.streams?.length > 0 && (
                            <div className="w-44">
                                <label className="label">{labels.stream}</label>
                                <select className="input" value={streamId} onChange={e => { setStreamId(e.target.value); load({ streamId: e.target.value }) }}>
                                    <option value="">All</option>
                                    {selectedClass.streams.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
                                </select>
                            </div>
                        )}
                        <div className="w-56">
                            <label className="label">{labels.term}</label>
                            <select className="input" value={termId} onChange={e => { setTermId(e.target.value); load({ termId: e.target.value }) }}>
                                <option value="">Select…</option>
                                {terms.map(t => <option key={t.id} value={t.id}>{t.academic_session?.name} — {t.name}</option>)}
                            </select>
                        </div>
                    </div>

                    {!classId || !termId ? (
                        <div className="card p-6 text-sm text-slate-600">Select a {labels.class.toLowerCase()} and {labels.term.toLowerCase()} above to view or build its timetable.</div>
                    ) : periods.length === 0 ? (
                        <div className="card p-6 text-sm text-slate-600">No periods configured yet. Set up your school's periods first.</div>
                    ) : (
                        <div className="card p-4">
                            <WeeklyGrid
                                schedule={schedule}
                                periods={periods}
                                renderCell={(entry, day, period) => entry ? (
                                    <button type="button" onClick={() => openEdit(entry)}
                                        className="w-full text-left rounded border border-blue-200 bg-blue-50 p-2 text-xs hover:border-blue-400">
                                        <p className="font-semibold text-slate-800">{entry.subject?.name}</p>
                                        <p className="text-slate-500">{entry.teacher?.full_name}</p>
                                        {entry.room && <p className="text-slate-400">Room {entry.room}</p>}
                                    </button>
                                ) : (
                                    <button type="button" onClick={() => openCreate(day, period)}
                                        className="w-full h-14 rounded border border-dashed border-slate-200 text-slate-300 hover:border-slate-400 hover:text-slate-500 text-xs">
                                        + Add
                                    </button>
                                )}
                            />
                        </div>
                    )}
                </div>

                {editing && (
                    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
                        <form onSubmit={submit} className="card w-full max-w-md p-6 shadow-lg space-y-4">
                            <h3 className="text-base font-semibold text-slate-900">
                                {editing.id ? 'Edit timetable entry' : `Schedule slot — ${editing.period?.name}`}
                            </h3>
                            {errors.general && <p className="text-sm text-red-700 bg-red-50 border border-red-200 rounded px-3 py-2">{errors.general}</p>}
                            <div>
                                <label className="label">Subject</label>
                                <select className="input" value={data.subject_id} onChange={e => setData('subject_id', e.target.value)}>
                                    <option value="">Select…</option>
                                    {subjects.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
                                </select>
                            </div>
                            <div>
                                <label className="label">Teacher</label>
                                <select className="input" value={data.teacher_id} onChange={e => setData('teacher_id', e.target.value)}>
                                    <option value="">Select…</option>
                                    {teachers.map(t => <option key={t.id} value={t.id}>{t.first_name} {t.last_name}</option>)}
                                </select>
                            </div>
                            <div>
                                <label className="label">Room (optional)</label>
                                <input className="input" value={data.room} onChange={e => setData('room', e.target.value)} />
                            </div>
                            <div className="flex justify-between gap-2">
                                {editing.id && (
                                    <button type="button" className="text-sm text-red-600 hover:underline" onClick={() => { remove(editing); setEditing(null) }}>Remove</button>
                                )}
                                <div className="flex gap-2 ml-auto">
                                    <button type="button" className="btn-secondary" onClick={() => setEditing(null)}>Cancel</button>
                                    <button type="submit" disabled={processing} className="btn-primary">{processing ? 'Saving…' : 'Save'}</button>
                                </div>
                            </div>
                        </form>
                    </div>
                )}
            </AdminLayout>
        </>
    )
}
