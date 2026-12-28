import { Head, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../../components/layout/AdminLayout'
import WeeklyTimetable from '../../../components/timetable/WeeklyTimetable'

const DAYS = [
    { value: 1, name: 'Monday' },
    { value: 2, name: 'Tuesday' },
    { value: 3, name: 'Wednesday' },
    { value: 4, name: 'Thursday' },
    { value: 5, name: 'Friday' },
    { value: 6, name: 'Saturday' },
]
const SECTION_LABEL = { junior: 'Junior (JSS)', senior: 'Senior (SSS)' }

const blankEntry = (classId) => ({
    class_id: classId ?? '',
    subject_id: '',
    teacher_id: '',
    day_of_week: 1,
    period_label: '',
    start_time: '08:00',
    end_time: '08:40',
})

export default function TimetableIndex({
    view = 'class',
    selected_class_id = null,
    selected_teacher_id = null,
    entries = [],
    classes = [],
    subjects = [],
    teachers = [],
}) {
    const [editingId, setEditingId] = useState(null)
    const form = useForm(blankEntry(selected_class_id))

    const selectedClass = classes.find(c => c.id === Number(form.data.class_id))
    // Offer only subjects/teachers matching the class section; keep the
    // current value selectable while editing so nothing silently resets.
    const subjectOptions = subjects.filter(s =>
        !selectedClass || s.section === selectedClass.section || s.id === Number(form.data.subject_id))
    const teacherOptions = teachers.filter(t =>
        !selectedClass || t.sections.includes(selectedClass.section) || t.id === Number(form.data.teacher_id))

    const switchView = (nextView, id) => {
        router.get('/admin/timetable',
            nextView === 'teacher' ? { view: 'teacher', teacher_id: id } : { view: 'class', class_id: id },
            { preserveScroll: true })
    }

    const startEdit = (entry) => {
        setEditingId(entry.id)
        form.clearErrors()
        form.setData({
            class_id: entry.class_id,
            subject_id: entry.subject_id,
            teacher_id: entry.teacher_id,
            day_of_week: entry.day_of_week,
            period_label: entry.period_label ?? '',
            start_time: entry.start_time,
            end_time: entry.end_time,
        })
    }

    const cancelEdit = () => {
        setEditingId(null)
        form.clearErrors()
        form.setData(blankEntry(selected_class_id))
    }

    const submit = (event) => {
        event.preventDefault()
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setEditingId(null)
                form.setData(blankEntry(selected_class_id))
            },
        }
        if (editingId) {
            form.put(`/admin/timetable/${editingId}`, options)
        } else {
            form.post('/admin/timetable', options)
        }
    }

    const remove = () => {
        if (!editingId) return
        if (window.confirm('Remove this timetable entry? Students and the teacher will no longer see this lesson.')) {
            router.delete(`/admin/timetable/${editingId}`, { preserveScroll: true, onSuccess: cancelEdit })
        }
    }

    const fieldError = (field) => form.errors[field] && (
        <span className="mt-1 block text-xs text-red-600" role="alert">{form.errors[field]}</span>
    )

    const gridTitle = view === 'teacher'
        ? (teachers.find(t => t.id === selected_teacher_id)?.full_name ?? 'Teacher')
        : (classes.find(c => c.id === selected_class_id)?.name ?? 'Class')

    return (
        <>
            <Head title="Timetable" />
            <AdminLayout title="Timetable">
                <div className="space-y-5">
                    <div>
                        <p className="eyebrow">Secondary module</p>
                        <h1 className="text-xl font-semibold text-slate-900">Class timetable</h1>
                        <p className="mt-1 max-w-2xl text-sm text-slate-500">
                            Weekly lessons for JSS and SSS classes. A teacher or a class can never be
                            double-booked — clashes are refused with the conflicting lesson named.
                            Students see their own class timetable in the student portal; teachers see
                            their own lessons.
                        </p>
                    </div>

                    <section className="panel overflow-hidden">
                        <div className="flex flex-wrap items-end gap-3 px-4 py-4 sm:px-5">
                            <div>
                                <h2 className="panel-title">{gridTitle} — weekly timetable</h2>
                                <p className="mt-1 text-xs text-slate-500">Select a lesson to edit or remove it.</p>
                            </div>
                            <div className="ml-auto flex flex-wrap items-end gap-2">
                                <div className="flex overflow-hidden rounded-lg border border-slate-300" role="group" aria-label="Timetable view">
                                    <button type="button" onClick={() => switchView('class', selected_class_id)}
                                        aria-pressed={view === 'class'}
                                        className={`px-3 py-2 text-sm font-medium ${view === 'class' ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 hover:bg-slate-50'}`}>
                                        By class
                                    </button>
                                    <button type="button" onClick={() => switchView('teacher', selected_teacher_id)}
                                        aria-pressed={view === 'teacher'}
                                        className={`px-3 py-2 text-sm font-medium ${view === 'teacher' ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 hover:bg-slate-50'}`}>
                                        By teacher
                                    </button>
                                </div>
                                {view === 'class' ? (
                                    <label className="block text-sm font-medium text-slate-700">Class
                                        <select value={selected_class_id ?? ''} aria-label="Class for timetable grid"
                                            onChange={e => switchView('class', e.target.value)}
                                            className="input mt-1 block">
                                            {classes.map(c => (
                                                <option key={c.id} value={c.id}>{c.name} ({SECTION_LABEL[c.section] ?? c.section})</option>
                                            ))}
                                        </select>
                                    </label>
                                ) : (
                                    <label className="block text-sm font-medium text-slate-700">Teacher
                                        <select value={selected_teacher_id ?? ''} aria-label="Teacher for timetable grid"
                                            onChange={e => switchView('teacher', e.target.value)}
                                            className="input mt-1 block">
                                            {teachers.map(t => (
                                                <option key={t.id} value={t.id}>{t.full_name}</option>
                                            ))}
                                        </select>
                                    </label>
                                )}
                            </div>
                        </div>
                        <WeeklyTimetable
                            entries={entries}
                            showClass={view === 'teacher'}
                            showTeacher={view === 'class'}
                            onSelectEntry={startEdit}
                            emptyText={classes.length
                                ? `No lessons timetabled for ${gridTitle} yet. Add the first one below.`
                                : 'Create a JSS or SSS class first, then timetable its lessons here.'}
                        />
                    </section>

                    <section className="panel px-4 py-4 sm:px-5">
                        <h2 className="panel-title">{editingId ? 'Edit lesson' : 'Add a lesson'}</h2>
                        <p className="mt-1 text-xs text-slate-500">
                            Subjects and teachers are limited to the class section (JSS/SSS) and the
                            teacher must be eligible for that section.
                        </p>
                        <form onSubmit={submit} className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <label className="block text-sm font-medium text-slate-700">Class
                                <select value={form.data.class_id} required
                                    onChange={e => form.setData('class_id', e.target.value)}
                                    className="input mt-1 block w-full">
                                    <option value="">Choose a class</option>
                                    {classes.map(c => (
                                        <option key={c.id} value={c.id}>{c.name} ({SECTION_LABEL[c.section] ?? c.section})</option>
                                    ))}
                                </select>
                                {fieldError('class_id')}
                            </label>
                            <label className="block text-sm font-medium text-slate-700">Subject
                                <select value={form.data.subject_id} required
                                    onChange={e => form.setData('subject_id', e.target.value)}
                                    className="input mt-1 block w-full">
                                    <option value="">Choose a subject</option>
                                    {subjectOptions.map(s => (
                                        <option key={s.id} value={s.id}>{s.name} ({SECTION_LABEL[s.section] ?? s.section})</option>
                                    ))}
                                </select>
                                {fieldError('subject_id')}
                            </label>
                            <label className="block text-sm font-medium text-slate-700">Teacher
                                <select value={form.data.teacher_id} required
                                    onChange={e => form.setData('teacher_id', e.target.value)}
                                    className="input mt-1 block w-full">
                                    <option value="">Choose a teacher</option>
                                    {teacherOptions.map(t => (
                                        <option key={t.id} value={t.id}>{t.full_name}</option>
                                    ))}
                                </select>
                                {fieldError('teacher_id')}
                                {selectedClass && !teacherOptions.length && (
                                    <span className="mt-1 block text-xs text-amber-700">
                                        No teacher is eligible for {SECTION_LABEL[selectedClass.section]} yet.
                                        Set teacher eligibility first.
                                    </span>
                                )}
                            </label>
                            <label className="block text-sm font-medium text-slate-700">Day
                                <select value={form.data.day_of_week} required
                                    onChange={e => form.setData('day_of_week', Number(e.target.value))}
                                    className="input mt-1 block w-full">
                                    {DAYS.map(day => <option key={day.value} value={day.value}>{day.name}</option>)}
                                </select>
                                {fieldError('day_of_week')}
                            </label>
                            <label className="block text-sm font-medium text-slate-700">Period label <span className="font-normal text-slate-400">(optional)</span>
                                <input value={form.data.period_label} maxLength={40} placeholder="e.g. Period 1"
                                    onChange={e => form.setData('period_label', e.target.value)}
                                    className="input mt-1 block w-full" />
                                {fieldError('period_label')}
                            </label>
                            <label className="block text-sm font-medium text-slate-700">Starts
                                <input type="time" value={form.data.start_time} required
                                    onChange={e => form.setData('start_time', e.target.value)}
                                    className="input mt-1 block w-full" />
                                {fieldError('start_time')}
                            </label>
                            <label className="block text-sm font-medium text-slate-700">Ends
                                <input type="time" value={form.data.end_time} required
                                    onChange={e => form.setData('end_time', e.target.value)}
                                    className="input mt-1 block w-full" />
                                {fieldError('end_time')}
                            </label>
                            <div className="flex flex-wrap items-end gap-2">
                                <button type="submit" disabled={form.processing} className="btn-primary">
                                    {form.processing ? 'Saving…' : editingId ? 'Save lesson' : 'Add lesson'}
                                </button>
                                {editingId && (
                                    <>
                                        <button type="button" onClick={cancelEdit} className="btn-secondary">Cancel</button>
                                        <button type="button" onClick={remove} className="btn-secondary">Remove</button>
                                    </>
                                )}
                            </div>
                        </form>
                    </section>
                </div>
            </AdminLayout>
        </>
    )
}
