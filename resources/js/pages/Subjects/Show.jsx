import { Head, Link, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { ConfirmModal } from '../../components/ui'

const CATEGORY_LABELS = {
    core: 'Core / Compulsory', sciences: 'Sciences',
    humanities: 'Humanities', languages: 'Languages',
    technical: 'Technical', arts: 'Arts', sports: 'Sports', other: 'Other',
}

function InfoRow({ label, value }) {
    return (
        <div className="flex flex-col sm:flex-row sm:gap-4">
            <dt className="text-xs font-medium text-slate-500 uppercase tracking-wide w-36 shrink-0 pt-0.5">{label}</dt>
            <dd className="text-sm text-slate-800">{value ?? '—'}</dd>
        </div>
    )
}

export default function SubjectsShow({ subject, classes = [], teachers = [] }) {
    const [showDelete, setShowDelete]         = useState(false)
    const [removeClass, setRemoveClass]       = useState(null)
    const [removeTeacher, setRemoveTeacher]   = useState(null)

    const classForm   = useForm({ class_id: '', subject_id: subject.id })
    const teacherForm = useForm({ subject_id: subject.id, class_id: '', stream_id: '' })

    const handleAssignClass = (e) => {
        e.preventDefault()
        classForm.post('/admin/subjects/assign-class', { onSuccess: () => classForm.reset('class_id') })
    }

    const handleAssignTeacher = (e) => {
        e.preventDefault()
        teacherForm.post(`/admin/subjects/teachers/${teacherForm.data.teacher_id}/assign`, {
            onSuccess: () => teacherForm.reset('class_id', 'stream_id', 'teacher_id'),
        })
    }

    const assignedClassIds = subject.classes?.map(c => c.id) ?? []

    // Streams for selected class in teacher assign form
    const selectedClass = classes.find(c => c.id === Number(teacherForm.data.class_id))
    const streamsForClass = selectedClass?.streams ?? []

    return (
        <>
            <Head title={subject.name} />
            <AdminLayout title="Subject">
                <div className="max-w-3xl space-y-5">
                    {/* Header card */}
                    <div className="card p-6">
                        <div className="flex items-start justify-between gap-3 flex-wrap">
                            <div>
                                <div className="flex items-center gap-3 mb-1">
                                    <h2 className="text-lg font-semibold text-slate-900">{subject.name}</h2>
                                    <code className="text-xs bg-slate-100 text-slate-600 px-1.5 py-0.5 rounded font-mono">
                                        {subject.code}
                                    </code>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {subject.school_level?.name && <span className="badge-blue">{subject.school_level.name}{subject.section ? ` · ${subject.section === 'junior' ? 'Junior' : 'Senior'}` : ''}</span>}
                                    <span className="badge-blue">{CATEGORY_LABELS[subject.category] ?? subject.category}</span>
                                    {subject.is_compulsory && <span className="badge-purple">Compulsory</span>}
                                    <span className={subject.is_active ? 'badge-green' : 'badge-gray'}>
                                        {subject.is_active ? 'Active' : 'Inactive'}
                                    </span>
                                </div>
                            </div>
                            <Link href={`/admin/subjects/${subject.id}/edit`} className="btn-secondary">Edit</Link>
                        </div>

                        <dl className="mt-4 pt-4 border-t border-slate-100 grid grid-cols-2 sm:grid-cols-4 gap-4">
                            <div>
                                <p className="text-xl font-bold text-slate-900">{subject.pass_mark}</p>
                                <p className="text-xs text-slate-500">Pass mark</p>
                            </div>
                            <div>
                                <p className="text-xl font-bold text-slate-900">{subject.max_mark}</p>
                                <p className="text-xs text-slate-500">Max mark</p>
                            </div>
                            <div>
                                <p className="text-xl font-bold text-slate-900">{subject.classes?.length ?? 0}</p>
                                <p className="text-xs text-slate-500">Classes</p>
                            </div>
                            <div>
                                <p className="text-xl font-bold text-slate-900">{subject.teachers?.length ?? 0}</p>
                                <p className="text-xs text-slate-500">Teachers</p>
                            </div>
                        </dl>

                        {subject.description && (
                            <p className="mt-3 text-sm text-slate-600">{subject.description}</p>
                        )}
                    </div>

                    {/* Class assignments */}
                    <div className="card p-6">
                        <h3 className="font-semibold text-slate-800 mb-4">Class Assignments</h3>

                        {subject.classes?.length > 0 ? (
                            <div className="space-y-2 mb-5">
                                {subject.classes.map(cls => (
                                    <div key={cls.id} className="flex items-center justify-between px-3 py-2 bg-slate-50 rounded-lg">
                                        <Link href={`/admin/classes/${cls.id}`} className="text-sm font-medium text-slate-800 hover:text-blue-700">
                                            {cls.name}
                                        </Link>
                                        <button
                                            onClick={() => setRemoveClass(cls)}
                                            className="text-xs text-red-600 hover:text-red-800"
                                        >
                                            Remove
                                        </button>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="text-sm text-slate-500 mb-4">Not assigned to any classes yet.</p>
                        )}

                        <form onSubmit={handleAssignClass} className="border-t border-slate-100 pt-4">
                            <p className="text-xs font-medium text-slate-600 uppercase tracking-wide mb-3">Assign to a class</p>
                            <div className="flex gap-3 items-end">
                                <div className="flex-1">
                                    <select
                                        className={`input ${classForm.errors.class_id ? 'input-error' : ''}`}
                                        value={classForm.data.class_id}
                                        onChange={e => classForm.setData('class_id', e.target.value)}
                                    >
                                        <option value="">Select class…</option>
                                        {classes
                                            .filter(c => !assignedClassIds.includes(c.id))
                                            .map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                                    </select>
                                    {classForm.errors.general && <p className="form-error">{classForm.errors.general}</p>}
                                </div>
                                <button
                                    type="submit"
                                    disabled={classForm.processing || !classForm.data.class_id}
                                    className="btn-primary"
                                >
                                    {classForm.processing ? 'Assigning…' : 'Assign'}
                                </button>
                            </div>
                        </form>
                    </div>

                    {/* Teacher allocations: Secondary only. In Primary the
                        class teacher of each stream teaches this subject
                        wherever it is configured for the class. */}
                    {subject.school_level?.code === 'primary' ? (
                    <div className="card p-6">
                        <h3 className="font-semibold text-slate-800 mb-2">Taught by the class teacher</h3>
                        <p className="text-sm text-slate-500">
                            Primary has no subject-teacher allocation. Where this subject is configured
                            for a class, that stream's class teacher teaches it and enters its scores.
                            Configure it per class in <Link href="/admin/primary" className="font-medium text-blue-700 hover:underline">Primary Management</Link>.
                        </p>
                    </div>
                    ) : (
                    <div className="card p-6">
                        <h3 className="font-semibold text-slate-800 mb-4">Teacher Allocations</h3>

                        {subject.teachers?.length > 0 ? (
                            <div className="space-y-2 mb-5">
                                {subject.teachers.map(teacher => (
                                    <div key={`${teacher.id}-${teacher.pivot?.class_id}`} className="flex items-center justify-between px-3 py-2 bg-slate-50 rounded-lg">
                                        <div className="flex items-center gap-3">
                                            <Link href={`/admin/teachers/${teacher.id}`} className="text-sm font-medium text-slate-800 hover:text-blue-700">
                                                {teacher.full_name}
                                            </Link>
                                            {teacher.pivot?.class_id && (
                                                <span className="text-xs text-slate-500">
                                                    — {classes.find(c => c.id === teacher.pivot.class_id)?.name ?? `Class ${teacher.pivot.class_id}`}
                                                </span>
                                            )}
                                        </div>
                                        <button
                                            onClick={() => setRemoveTeacher({ teacher, classId: teacher.pivot?.class_id })}
                                            className="text-xs text-red-600 hover:text-red-800"
                                        >
                                            Remove
                                        </button>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="text-sm text-slate-500 mb-4">No teachers allocated yet.</p>
                        )}

                        <form
                            onSubmit={(e) => {
                                e.preventDefault()
                                teacherForm.post(`/admin/subjects/teachers/${teacherForm.data.teacher_id}/assign`, {
                                    onSuccess: () => teacherForm.reset('class_id', 'stream_id', 'teacher_id'),
                                })
                            }}
                            className="border-t border-slate-100 pt-4"
                        >
                            <p className="text-xs font-medium text-slate-600 uppercase tracking-wide mb-3">Allocate a teacher</p>
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                                <div>
                                    <label className="label">Teacher</label>
                                    <select
                                        className="input"
                                        value={teacherForm.data.teacher_id ?? ''}
                                        onChange={e => teacherForm.setData('teacher_id', e.target.value)}
                                    >
                                        <option value="">Select teacher…</option>
                                        {teachers.map(t => <option key={t.id} value={t.id}>{t.full_name}</option>)}
                                    </select>
                                </div>
                                <div>
                                    <label className="label">Class</label>
                                    <select
                                        className="input"
                                        value={teacherForm.data.class_id}
                                        onChange={e => { teacherForm.setData('class_id', e.target.value); teacherForm.setData('stream_id', '') }}
                                    >
                                        <option value="">Select class…</option>
                                        {assignedClassIds.map(cid => {
                                            const cls = classes.find(c => c.id === cid)
                                            return cls ? <option key={cls.id} value={cls.id}>{cls.name}</option> : null
                                        })}
                                    </select>
                                </div>
                                <div>
                                    <label className="label">Stream (optional)</label>
                                    <select
                                        className="input"
                                        value={teacherForm.data.stream_id}
                                        onChange={e => teacherForm.setData('stream_id', e.target.value)}
                                        disabled={streamsForClass.length === 0}
                                    >
                                        <option value="">All streams</option>
                                        {streamsForClass.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
                                    </select>
                                </div>
                            </div>
                            <button
                                type="submit"
                                disabled={teacherForm.processing || !teacherForm.data.teacher_id || !teacherForm.data.class_id}
                                className="btn-primary mt-3"
                            >
                                {teacherForm.processing ? 'Allocating…' : 'Allocate Teacher'}
                            </button>
                        </form>
                    </div>
                    )}

                    {/* Danger zone */}
                    <div className="card p-6 border-red-100">
                        <h3 className="font-semibold text-red-700 mb-3">Danger Zone</h3>
                        <button onClick={() => setShowDelete(true)} className="btn-danger">
                            Delete subject
                        </button>
                    </div>
                </div>

                <ConfirmModal
                    open={showDelete}
                    title="Delete subject"
                    message={`Delete "${subject.name}"? Subjects with results cannot be deleted.`}
                    confirmLabel="Delete"
                    dangerous
                    onConfirm={() => router.delete(`/admin/subjects/${subject.id}`, { onSuccess: () => router.visit('/admin/subjects') })}
                    onCancel={() => setShowDelete(false)}
                />
                <ConfirmModal
                    open={!!removeClass}
                    title="Remove class assignment"
                    message={`Remove "${subject.name}" from ${removeClass?.name}?`}
                    confirmLabel="Remove"
                    dangerous
                    onConfirm={() => router.delete(`/admin/subjects/${subject.id}/classes/${removeClass.id}`, { onSuccess: () => setRemoveClass(null) })}
                    onCancel={() => setRemoveClass(null)}
                />
                <ConfirmModal
                    open={!!removeTeacher}
                    title="Remove teacher allocation"
                    message={`Remove ${removeTeacher?.teacher?.full_name}'s allocation for "${subject.name}"?`}
                    confirmLabel="Remove"
                    dangerous
                    onConfirm={() => router.delete(
                        `/admin/subjects/teachers/${removeTeacher.teacher.id}/${subject.id}/classes/${removeTeacher.classId}`,
                        { onSuccess: () => setRemoveTeacher(null) }
                    )}
                    onCancel={() => setRemoveTeacher(null)}
                />
            </AdminLayout>
        </>
    )
}
