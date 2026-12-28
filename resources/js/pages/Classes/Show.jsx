import { Head, Link, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { Field, Input, ConfirmModal } from '../../components/ui'
import { useLearnerTerms } from '../../hooks/useLabels'

export default function ClassesShow({ class: cls }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const [editStream, setEditStream]   = useState(null)
    const [deleteStream, setDeleteStream] = useState(null)

    const addForm = useForm({ class_id: cls.id, name: '', capacity: 40, is_active: true })
    const editForm = useForm({ name: '', capacity: 40, is_active: true })

    const handleAddStream = (e) => {
        e.preventDefault()
        addForm.post('/admin/classes/streams', { onSuccess: () => addForm.reset('name') })
    }

    const handleEditStream = (e) => {
        e.preventDefault()
        editForm.put(`/admin/classes/streams/${editStream.id}`, { onSuccess: () => setEditStream(null) })
    }

    const openEditStream = (stream) => {
        setEditStream(stream)
        editForm.setData({ name: stream.name, capacity: stream.capacity, is_active: stream.is_active })
    }

    return (
        <>
            <Head title={cls.name} />
            <AdminLayout title={cls.name}>
                <div className="max-w-3xl space-y-5">
                    {/* Header */}
                    <div className="card p-6">
                        <div className="flex items-start justify-between">
                            <div>
                                <h2 className="text-lg font-semibold text-slate-900">{cls.name}</h2>
                                {cls.school_level?.name && <p className="text-sm text-blue-700">{cls.school_level.name}{cls.section ? ` · ${cls.section === 'junior' ? 'Junior Secondary' : 'Senior Secondary'}` : ''}</p>}
                                {cls.level && <p className="text-sm text-slate-500">{cls.level}</p>}
                            </div>
                            <div className="flex gap-2">
                                <span className={`badge ${cls.is_active ? 'badge-green' : 'badge-gray'}`}>
                                    {cls.is_active ? 'Active' : 'Inactive'}
                                </span>
                                <Link href={`/admin/classes/${cls.id}/edit`} className="btn-secondary text-xs">
                                    Edit
                                </Link>
                            </div>
                        </div>
                        <div className="grid grid-cols-3 gap-4 mt-4 pt-4 border-t border-slate-100">
                            <div>
                                <p className="text-2xl font-bold text-slate-900">{cls.students_count ?? 0}</p>
                                <p className="text-xs text-slate-500">Enrolled {learnerTerms}</p>
                            </div>
                            <div>
                                <p className="text-2xl font-bold text-slate-900">{cls.streams?.length ?? 0}</p>
                                <p className="text-xs text-slate-500">Streams</p>
                            </div>
                            <div>
                                <p className="text-2xl font-bold text-slate-900">{cls.capacity}</p>
                                <p className="text-xs text-slate-500">Capacity</p>
                            </div>
                        </div>
                    </div>

                    {/* Streams */}
                    <div className="card p-6">
                        <h3 className="font-semibold text-slate-800 mb-4">Streams</h3>

                        {cls.streams?.length > 0 ? (
                            <div className="space-y-2 mb-6">
                                {cls.streams.map(stream => (
                                    <div key={stream.id} className="flex items-center justify-between px-4 py-3 bg-slate-50 rounded-lg">
                                        <div className="flex items-center gap-4">
                                            <span className="font-medium text-slate-800">{stream.name}</span>
                                            <span className="text-xs text-slate-500">
                                                {stream.students_count ?? 0} / {stream.capacity} {learnerTerms}
                                            </span>
                                            <span className={`badge text-xs ${stream.is_active ? 'badge-green' : 'badge-gray'}`}>
                                                {stream.is_active ? 'Active' : 'Inactive'}
                                            </span>
                                        </div>
                                        <div className="flex gap-2">
                                            <button onClick={() => openEditStream(stream)} className="btn-ghost text-xs py-1 px-2">Edit</button>
                                            <button onClick={() => setDeleteStream(stream)} className="btn-ghost text-xs py-1 px-2 text-red-600">Remove</button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="text-sm text-slate-500 mb-4">No streams added yet.</p>
                        )}

                        {/* Add stream form */}
                        <form onSubmit={handleAddStream} className="border-t border-slate-100 pt-4">
                            <p className="text-xs font-medium text-slate-600 mb-3 uppercase tracking-wide">Add a stream</p>
                            <div className="flex flex-wrap gap-3 items-end">
                                <div className="flex-1 min-w-32">
                                    <label className="label">Stream name</label>
                                    <Input
                                        value={addForm.data.name}
                                        onChange={e => addForm.setData('name', e.target.value)}
                                        placeholder="e.g. East, Red, A"
                                        error={addForm.errors.name}
                                    />
                                </div>
                                <div className="w-28">
                                    <label className="label">Capacity</label>
                                    <Input
                                        type="number"
                                        min={1}
                                        value={addForm.data.capacity}
                                        onChange={e => addForm.setData('capacity', e.target.value)}
                                    />
                                </div>
                                <button
                                    type="submit"
                                    disabled={addForm.processing || !addForm.data.name}
                                    className="btn-primary mb-0.5"
                                >
                                    {addForm.processing ? 'Adding…' : 'Add Stream'}
                                </button>
                            </div>
                            {addForm.errors.general && <p className="form-error mt-2">{addForm.errors.general}</p>}
                        </form>
                    </div>

                    {/* Teachers */}
                    <div className="card p-6">
                        <h3 className="font-semibold text-slate-800 mb-3">Assigned Teachers</h3>
                        {cls.teachers?.length > 0 ? (
                            <div className="space-y-2">
                                {cls.teachers.map(t => (
                                    <div key={t.id} className="flex items-center justify-between px-3 py-2 bg-slate-50 rounded-lg">
                                        <div className="flex items-center gap-3">
                                            <Link href={`/admin/teachers/${t.id}`} className="text-sm font-medium text-slate-800 hover:text-blue-700">
                                                {t.full_name}
                                            </Link>
                                            {t.pivot?.is_class_teacher && (
                                                <span className="badge-blue text-xs">Class Teacher</span>
                                            )}
                                        </div>
                                        <span className="text-xs text-slate-500">{t.specialization ?? '—'}</span>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="text-sm text-slate-500">No teachers assigned. Assign from the teacher profile.</p>
                        )}
                    </div>
                </div>

                {/* Edit stream modal */}
                {editStream && (
                    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
                        <div className="card w-full max-w-sm p-6 shadow-lg">
                            <h3 className="font-semibold text-slate-900 mb-4">Edit stream: {editStream.name}</h3>
                            <form onSubmit={handleEditStream} className="space-y-4">
                                <Field label="Stream name" error={editForm.errors.name} required>
                                    <Input
                                        value={editForm.data.name}
                                        onChange={e => editForm.setData('name', e.target.value)}
                                        error={editForm.errors.name}
                                        autoFocus
                                    />
                                </Field>
                                <Field label="Capacity" error={editForm.errors.capacity}>
                                    <Input
                                        type="number"
                                        min={1}
                                        value={editForm.data.capacity}
                                        onChange={e => editForm.setData('capacity', e.target.value)}
                                    />
                                </Field>
                                <label className="flex items-center gap-2 text-sm text-slate-700">
                                    <input
                                        type="checkbox"
                                        checked={editForm.data.is_active}
                                        onChange={e => editForm.setData('is_active', e.target.checked)}
                                        className="w-4 h-4 rounded border-slate-300 text-blue-600"
                                    />
                                    Active
                                </label>
                                <div className="flex gap-3 justify-end pt-2">
                                    <button type="button" onClick={() => setEditStream(null)} className="btn-secondary">Cancel</button>
                                    <button type="submit" disabled={editForm.processing} className="btn-primary">Save</button>
                                </div>
                            </form>
                        </div>
                    </div>
                )}

                <ConfirmModal
                    open={!!deleteStream}
                    title="Remove stream"
                    message={`Remove stream "${deleteStream?.name}"? Streams with enrolled ${learnerTerms} cannot be deleted.`}
                    confirmLabel="Remove"
                    dangerous
                    onConfirm={() => router.delete(`/admin/classes/streams/${deleteStream.id}`, { onSuccess: () => setDeleteStream(null) })}
                    onCancel={() => setDeleteStream(null)}
                />
            </AdminLayout>
        </>
    )
}
