import { Head, Link, router, usePage } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { StatusBadge, ConfirmModal } from '../../components/ui'
import { Avatar } from '../../components/ImageUpload'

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
    const { module: levelModule } = usePage().props
    const learner = levelModule?.learner_label ?? 'Learner'
    const learners = levelModule?.learner_label_plural ?? 'Learners'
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
            <AdminLayout title={`${learner} Profile`}>
                <div className="max-w-3xl space-y-5">
                    {/* Header card */}
                    <div className="card p-6 flex items-start gap-4">
                        <Avatar photoUrl={student.photo_url} firstName={student.first_name} lastName={student.last_name} className="w-14 h-14 text-xl" />
                        <div className="flex-1 min-w-0">
                            <div className="flex items-start justify-between gap-3 flex-wrap">
                                <div>
                                    <h2 className="text-lg font-semibold text-slate-900">{student.full_name}</h2>
                                    <p className="text-sm text-slate-500 font-mono">{student.admission_number}</p>
                                </div>
                                <StatusBadge status={student.status} />
                            </div>
                            <div className="flex flex-wrap gap-4 mt-2 text-sm text-slate-600">
                                <span>{student.school_level?.name ?? 'Level not assigned'}</span>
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
                            <InfoRow label="School level" value={student.school_level?.name} />
                            <InfoRow label="Date of birth"  value={new Date(student.date_of_birth).toLocaleDateString()} />
                            <InfoRow label="Gender"         value={student.gender} />
                            <InfoRow label="Admitted"       value={new Date(student.admission_date).toLocaleDateString()} />
                            <InfoRow label="External Registration No."      value={student.external_registration_number} />
                            <InfoRow label="Birth cert."    value={student.birth_certificate_number} />
                            <InfoRow label="Address"        value={student.address} />
                        </dl>
                    </div>

                    {/* Placement history */}
                    <div className="card p-6">
                        <h3 className="font-semibold text-slate-800 mb-4">Academic Placement History</h3>
                        {student.enrollments?.length ? (
                            <div className="space-y-4">
                                {student.enrollments.map((enrollment) => (
                                    <div key={enrollment.id} className="border-b border-slate-100 pb-3 last:border-0">
                                        <p className="font-medium text-sm text-slate-800">
                                            {enrollment.academic_session?.name ?? 'Academic session'}
                                        </p>
                                        <p className="text-sm text-slate-600">
                                            {enrollment.class?.name ?? 'Class not recorded'}
                                            {enrollment.stream?.name ? ` · ${enrollment.stream.name}` : ''}
                                        </p>
                                        <p className="text-xs text-slate-500 mt-1">
                                            {enrollment.status} · {enrollment.enrolled_on ?? 'Start date not recorded'}
                                            {enrollment.left_on ? ` to ${enrollment.left_on}` : ''}
                                        </p>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="text-sm text-slate-500">No session enrollment history recorded yet.</p>
                        )}

                        {student.promotions?.length > 0 && (
                            <div className="mt-5 border-t border-slate-100 pt-4">
                                <h4 className="text-sm font-semibold text-slate-800 mb-3">Promotion and transfer decisions</h4>
                                <div className="space-y-3">
                                    {student.promotions.map((promotion) => (
                                        <div key={promotion.id} className="text-sm">
                                            <p className="text-slate-800">
                                                {promotion.from_class?.name ?? 'Previous class'} → {promotion.to_class?.name ?? 'No destination class'}
                                            </p>
                                            <p className="text-xs text-slate-500">
                                                {promotion.from_year} to {promotion.to_year} · {promotion.status}
                                                {promotion.approved_by?.name ? ` · Approved by ${promotion.approved_by.name}` : ''}
                                            </p>
                                            {promotion.remarks && <p className="text-xs text-slate-600 mt-1">{promotion.remarks}</p>}
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}

                        {student.enrollment_changes?.length > 0 && (
                            <div className="mt-5 border-t border-slate-100 pt-4">
                                <h4 className="text-sm font-semibold text-slate-800 mb-3">Class reassignment log</h4>
                                <div className="space-y-3">
                                    {student.enrollment_changes.map((change) => (
                                        <div key={change.id} className="text-sm">
                                            <p className="text-slate-800">
                                                {change.previous_class?.name ?? 'Unassigned'} → {change.new_class?.name ?? 'Unknown class'}
                                            </p>
                                            <p className="text-xs text-slate-500">
                                                {new Date(change.changed_at).toLocaleString()} · {change.changed_by?.name ?? 'Administrator'}
                                            </p>
                                            {change.reason && <p className="text-xs text-slate-600 mt-1">{change.reason}</p>}
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}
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
                            <p className="text-sm text-slate-500">No portal account yet. The Level Admin issues {learner.toLowerCase()} portal access after the {learner.toLowerCase()} is allocated to this level.</p>
                        )}
                    </div>

                    {/* Danger zone */}
                    <div className="card p-6 border-red-100">
                        <h3 className="font-semibold text-red-700 mb-3">Danger Zone</h3>
                        <div className="flex flex-wrap gap-3">
                            <button onClick={() => setShowArchive(true)} className="btn-secondary text-amber-700">
                                Archive {learner.toLowerCase()}
                            </button>
                            <button onClick={() => setShowDelete(true)} className="btn-danger">
                                Delete record
                            </button>
                        </div>
                    </div>
                </div>

                <ConfirmModal
                    open={showDelete}
                    title={`Delete ${learner.toLowerCase()} record`}
                    message={`Permanently delete ${student.full_name}? ${learners} with results cannot be deleted.`}
                    confirmLabel="Delete"
                    dangerous
                    onConfirm={handleDelete}
                    onCancel={() => setShowDelete(false)}
                />
                <ConfirmModal
                    open={showArchive}
                    title={`Archive ${learner.toLowerCase()}`}
                    message={`Archive ${student.full_name}? Their record is preserved but they will be removed from active lists.`}
                    confirmLabel="Archive"
                    onConfirm={handleArchive}
                    onCancel={() => setShowArchive(false)}
                />
            </AdminLayout>
        </>
    )
}
