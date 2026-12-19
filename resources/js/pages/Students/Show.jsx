import { Head, Link, router } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { StatusBadge, ConfirmModal } from '../../components/ui'

function InfoRow({ label, value }) {
    return (
        <div className="flex flex-col sm:flex-row sm:gap-4">
            <dt className="text-xs font-medium text-slate-500 uppercase tracking-wide w-40 shrink-0 mb-0.5 sm:mb-0 pt-0.5">
                {label}
            </dt>
            <dd className="text-sm text-slate-800">{value ?? '—'}</dd>
        </div>
    )
}

export default function StudentsShow({ student }) {
    const [showDelete, setShowDelete]   = useState(false)
    const [showArchive, setShowArchive] = useState(false)

    const handleDelete = () => {
        router.delete(`/admin/students/${student.id}`, {
            onSuccess: () => router.visit('/admin/students'),
        })
    }

    const handleArchive = () => {
        router.post(`/admin/students/${student.id}/archive`, {}, {
            onSuccess: () => setShowArchive(false),
        })
    }

    return (
        <>
            <Head title={student.full_name} />
            <AdminLayout title="Student Profile">
                <div className="max-w-3xl space-y-5">
                    {/* Header card */}
                    <div className="card p-6 flex items-start gap-4">
                        <div className="w-14 h-14 rounded-full bg-blue-100 flex items-center justify-center shrink-0">
                            <span className="text-blue-700 font-semibold text-xl">
                                {student.first_name[0]}{student.last_name[0]}
                            </span>
                        </div>
                        <div className="flex-1 min-w-0">
                            <div className="flex items-start justify-between gap-3 flex-wrap">
                                <div>
                                    <h2 className="text-lg font-semibold text-slate-900">{student.full_name}</h2>
                                    <p className="text-sm text-slate-500 font-mono">{student.admission_number}</p>
                                </div>
                                <StatusBadge status={student.status} />
                            </div>
                            <div className="flex flex-wrap gap-4 mt-2 text-sm text-slate-600">
                                <span>{student.schoolLevel?.name ?? 'Level not assigned'}</span>
                                <span>· {student.class?.name ?? 'Awaiting class placement'}</span>
                                {student.stream && <span>· {student.stream.name}</span>}
                                <span>· {student.gender}</span>
                                <span>· Age {student.age}</span>
                            </div>
                        </div>
                        <div className="flex gap-2 shrink-0">
                            <Link href={`/admin/students/${student.id}/edit`} className="btn-secondary">
                                Edit
                            </Link>
                        </div>
                    </div>

                    {/* Details */}
                    <div className="card p-6">
                        <h3 className="font-semibold text-slate-800 mb-4">Personal Details</h3>
                        <dl className="space-y-3">
                            <InfoRow label="Full name"      value={student.full_name} />
                            <InfoRow label="School level" value={student.schoolLevel?.name} />
                            <InfoRow label="Date of birth"  value={new Date(student.date_of_birth).toLocaleDateString()} />
                            <InfoRow label="Gender"         value={student.gender} />
                            <InfoRow label="Admitted"       value={new Date(student.admission_date).toLocaleDateString()} />
                            <InfoRow label="External Registration No."      value={student.external_registration_number} />
                            <InfoRow label="Birth cert."    value={student.birth_certificate_number} />
                            <InfoRow label="Address"        value={student.address} />
                        </dl>
                    </div>

                    {/* Guardian */}
                    <div className="card p-6">
                        <h3 className="font-semibold text-slate-800 mb-4">Guardian / Parent</h3>
                        <dl className="space-y-3">
                            <InfoRow label="Name"         value={student.guardian_name} />
                            <InfoRow label="Relationship" value={student.guardian_relationship} />
                            <InfoRow label="Phone"        value={student.guardian_phone} />
                            <InfoRow label="Email"        value={student.guardian_email} />
                        </dl>
                    </div>

                    {/* Portal */}
                    <div className="card p-6">
                        <h3 className="font-semibold text-slate-800 mb-2">Portal Account</h3>
                        {student.user ? (
                            <dl className="space-y-3">
                                <InfoRow label="Login ID" value={student.user.login_id} />
                                <InfoRow label="Recovery method" value={student.user.recovery_method} />
                                <InfoRow label="Recovery contact" value={student.user.recovery_contact} />
                                <InfoRow label="Recovery verification" value={student.user.recovery_verified_at ? 'Verified' : 'Not verified'} />
                                <InfoRow label="Activated" value={student.user.account_activated_at ? new Date(student.user.account_activated_at).toLocaleString() : 'First login pending'} />
                                <InfoRow label="Status" value={student.user.is_active ? 'Active' : 'Disabled'} />
                                <InfoRow label="Last login" value={student.user.last_login_at
                                    ? new Date(student.user.last_login_at).toLocaleString()
                                    : 'Never'
                                } />
                            </dl>
                        ) : (
                            <p className="text-sm text-slate-500">No portal account yet. The Level Admin issues student portal access after the student is allocated to this level.</p>
                        )}
                    </div>

                    {/* Danger zone */}
                    <div className="card p-6 border-red-100">
                        <h3 className="font-semibold text-red-700 mb-3">Danger Zone</h3>
                        <div className="flex flex-wrap gap-3">
                            <button onClick={() => setShowArchive(true)} className="btn-secondary text-amber-700">
                                Archive student
                            </button>
                            <button onClick={() => setShowDelete(true)} className="btn-danger">
                                Delete record
                            </button>
                        </div>
                    </div>
                </div>

                <ConfirmModal
                    open={showDelete}
                    title="Delete student record"
                    message={`Permanently delete ${student.full_name}? Students with results cannot be deleted.`}
                    confirmLabel="Delete"
                    dangerous
                    onConfirm={handleDelete}
                    onCancel={() => setShowDelete(false)}
                />
                <ConfirmModal
                    open={showArchive}
                    title="Archive student"
                    message={`Archive ${student.full_name}? Their record is preserved but they will be removed from active lists.`}
                    confirmLabel="Archive"
                    onConfirm={handleArchive}
                    onCancel={() => setShowArchive(false)}
                />
            </AdminLayout>
        </>
    )
}
