import { Head, Link, router } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { EmptyState, ConfirmModal } from '../../components/ui'
import { useLearnerTerms } from '../../hooks/useLabels'

export default function ClassesIndex({ classes }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const [deleteTarget, setDelete] = useState(null)

    const confirmDelete = () => {
        router.delete(`/admin/classes/${deleteTarget.id}`, {
            onSuccess: () => setDelete(null),
        })
    }

    return (
        <>
            <Head title="Classes" />
            <AdminLayout title="Classes">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Classes</h2>
                            <p className="page-subtitle">{classes.length} class{classes.length !== 1 ? 'es' : ''} configured</p>
                        </div>
                        <Link href="/admin/classes/create" className="btn-primary">
                            <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4v16m8-8H4" />
                            </svg>
                            New Class
                        </Link>
                    </div>

                    {classes.length === 0 ? (
                        <div className="card">
                            <EmptyState
                                title="No classes yet"
                                description="Create your first class to start organising {learnerTerms}."
                                action={<Link href="/admin/classes/create" className="btn-primary">Create Class</Link>}
                            />
                        </div>
                    ) : (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                            {classes.map((cls) => (
                                <div key={cls.id} className="card p-5 flex flex-col gap-3">
                                    <div className="flex items-start justify-between">
                                        <div>
                                            <h3 className="font-semibold text-slate-900">{cls.name}</h3>
                                            {cls.school_level?.name && <p className="text-xs text-blue-700 mt-0.5">{cls.school_level.name}{cls.section ? ` · ${cls.section === 'junior' ? 'Junior Secondary' : 'Senior Secondary'}` : ''}</p>}
                                            {cls.level && <p className="text-xs text-slate-500 mt-0.5">{cls.level}</p>}
                                        </div>
                                        <span className={`badge ${cls.is_active ? 'badge-green' : 'badge-gray'}`}>
                                            {cls.is_active ? 'Active' : 'Inactive'}
                                        </span>
                                    </div>

                                    {/* Stats */}
                                    <div className="grid grid-cols-3 gap-2 py-3 border-y border-slate-100">
                                        <div className="text-center">
                                            <p className="text-xl font-bold text-slate-900">{cls.students_count}</p>
                                            <p className="text-xs text-slate-500">{learnerLabels}</p>
                                        </div>
                                        <div className="text-center">
                                            <p className="text-xl font-bold text-slate-900">{cls.streams_count}</p>
                                            <p className="text-xs text-slate-500">Streams</p>
                                        </div>
                                        <div className="text-center">
                                            <p className="text-xl font-bold text-slate-900">{cls.capacity}</p>
                                            <p className="text-xs text-slate-500">Capacity</p>
                                        </div>
                                    </div>

                                    {/* Streams */}
                                    {cls.streams?.length > 0 && (
                                        <div className="flex flex-wrap gap-1">
                                            {cls.streams.map(s => (
                                                <span key={s.id} className="badge-gray text-xs">
                                                    {s.name} ({s.students_count})
                                                </span>
                                            ))}
                                        </div>
                                    )}

                                    <div className="flex gap-2 pt-1">
                                        <Link href={`/admin/classes/${cls.id}`} className="btn-secondary flex-1 justify-center text-xs py-1.5">
                                            Manage
                                        </Link>
                                        <button
                                            onClick={() => router.post(`/admin/classes/${cls.id}/toggle-active`)}
                                            className="btn-ghost text-xs py-1.5 px-3"
                                        >
                                            {cls.is_active ? 'Deactivate' : 'Activate'}
                                        </button>
                                        <button onClick={() => setDelete(cls)} className="btn-ghost text-xs py-1.5 px-3 text-red-600">
                                            Delete
                                        </button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>

                <ConfirmModal
                    open={!!deleteTarget}
                    title="Delete class"
                    message={`Delete "${deleteTarget?.name}"? Classes with enrolled ${learnerTerms} cannot be deleted.`}
                    confirmLabel="Delete"
                    dangerous
                    onConfirm={confirmDelete}
                    onCancel={() => setDelete(null)}
                />
            </AdminLayout>
        </>
    )
}
