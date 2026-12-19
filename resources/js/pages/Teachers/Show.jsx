import { Head, Link, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { ConfirmModal } from '../../components/ui'

const STATUS_COLORS = {
    active: 'badge-green', inactive: 'badge-gray', on_leave: 'badge-blue',
    suspended: 'badge-orange', resigned: 'badge-red', retired: 'badge-purple',
}

function InfoRow({ label, value }) {
    return (
        <div className="flex flex-col sm:flex-row sm:gap-4">
            <dt className="text-xs font-medium text-slate-500 uppercase tracking-wide w-40 shrink-0 pt-0.5">{label}</dt>
            <dd className="text-sm text-slate-800">{value ?? '—'}</dd>
        </div>
    )
}

export default function TeachersShow({ teacher, classes = [] }) {
    const [showDelete, setShowDelete]     = useState(false)
    const [removeClass, setRemoveClass]   = useState(null)

    const { data, setData, post, processing, errors, reset } = useForm({
        class_id: '',
        is_class_teacher: false,
    })

    const handleAssign = (e) => {
        e.preventDefault()
        post(`/admin/teachers/${teacher.id}/assign-class`, {
            onSuccess: () => reset(),
        })
    }

    const confirmRemoveClass = () => {
        router.delete(`/admin/teachers/${teacher.id}/classes/${removeClass.id}`, {
            onSuccess: () => setRemoveClass(null),
        })
    }

    return (
        <>
            <Head title={teacher.full_name} />
            <AdminLayout title="Teacher Profile">
                <div className="max-w-3xl space-y-5">
                    {/* Header */}
                    <div className="card p-6 flex items-start gap-4">
                        <div className="w-14 h-14 rounded-full bg-green-100 flex items-center justify-center shrink-0">
                            <span className="text-green-700 font-semibold text-xl">
                                {teacher.first_name[0]}{teacher.last_name[0]}
                            </span>
                        </div>
                        <div className="flex-1 min-w-0">
                            <div className="flex items-start justify-between gap-3 flex-wrap">
                                <div>
                                    <h2 className="text-lg font-semibold text-slate-900">{teacher.full_name}</h2>
                                    <p className="text-sm text-slate-500 font-mono">{teacher.employee_number}</p>
                                </div>
                                <span className={STATUS_COLORS[teacher.status] ?? 'badge-gray'}>
                                    {teacher.status.replace('_', ' ')}
                                </span>
                            </div>
                            <div className="flex flex-wrap gap-4 mt-2 text-sm text-slate-600">
                                {teacher.specialization && <span>{teacher.specialization}</span>}
                                {teacher.qualification && <span>· {teacher.qualification}</span>}
                            </div>
                        </div>
                        <div className="flex flex-wrap gap-2 shrink-0"><Link href={`/admin/teachers/${teacher.id}/eligibility`} className="btn-secondary">Eligibility</Link><Link href={`/admin/teachers/${teacher.id}/edit`} className="btn-secondary">Edit</Link></div>
                    </div>

                    {/* Details */}
                    <div className="card p-6">
                        <h3 className="font-semibold text-slate-800 mb-4">Personal Details</h3>
                        <dl className="space-y-3">
                            <InfoRow label="Full name"     value={teacher.full_name} />
                            <InfoRow label="Date of birth" value={teacher.date_of_birth ? new Date(teacher.date_of_birth).toLocaleDateString() : null} />
                            <InfoRow label="Gender"        value={teacher.gender} />
                            <InfoRow label="Phone"         value={teacher.phone} />
                            <InfoRow label="Email"         value={teacher.email} />
                            <InfoRow label="Address"       value={teacher.address} />
                            <InfoRow label="Date joined"   value={new Date(teacher.date_joined).toLocaleDateString()} />
                            <InfoRow label="External Registration Number"    value={teacher.external_registration_number} />
                            <InfoRow label="National ID"   value={teacher.national_id} />
                        </dl>
                    </div>

                    {/* Portal access and recovery details */}
                    {teacher.user && (
                        <div className="card p-6">
                            <h3 className="font-semibold text-slate-800 mb-4">Portal Access</h3>
                            <dl className="space-y-3">
                                <InfoRow label="Login ID" value={teacher.user.login_id} />
                                <InfoRow label="Account status" value={teacher.user.is_active ? 'Active' : 'Disabled'} />
                                <InfoRow label="Activation" value={teacher.user.account_activated_at ? new Date(teacher.user.account_activated_at).toLocaleString() : 'First login pending'} />
                                <InfoRow label="Recovery method" value={teacher.user.recovery_method} />
                                <InfoRow label="Recovery contact" value={teacher.user.recovery_contact} />
                                <InfoRow label="Recovery verification" value={teacher.user.recovery_verified_at ? 'Verified' : 'Not verified'} />
                            </dl>
                            <p className="mt-3 text-xs text-slate-500">
                                Only the initial temporary password is shown when the account is issued. Current passwords are never retrievable.
                            </p>
                        </div>
                    )}

                    {/* Class Assignments */}
                    <div className="card p-6">
                        <h3 className="font-semibold text-slate-800 mb-4">Class Assignments</h3>

                        {teacher.classes?.length > 0 ? (
                            <div className="space-y-2 mb-5">
                                {teacher.classes.map((cls) => (
                                    <div key={cls.id} className="flex items-center justify-between py-2 px-3 bg-slate-50 rounded-lg">
                                        <div className="flex items-center gap-3">
                                            <span className="text-sm font-medium text-slate-800">{cls.name}</span>
                                            {cls.pivot?.is_class_teacher && (
                                                <span className="badge-blue text-xs">Class Teacher</span>
                                            )}
                                        </div>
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
                            <p className="text-sm text-slate-500 mb-4">No classes assigned yet.</p>
                        )}

                        {/* Assign form */}
                        <form onSubmit={handleAssign} className="border-t border-slate-100 pt-4">
                            <p className="text-xs font-medium text-slate-600 mb-3 uppercase tracking-wide">Assign to a class</p>
                            <div className="flex flex-wrap gap-3 items-end">
                                <div className="flex-1 min-w-40">
                                    <select
                                        className={`input ${errors.class_id ? 'input-error' : ''}`}
                                        value={data.class_id}
                                        onChange={e => setData('class_id', e.target.value)}
                                    >
                                        <option value="">Select class…</option>
                                        {classes
                                            .filter(c => !teacher.classes?.find(tc => tc.id === c.id))
                                            .map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                                    </select>
                                    {errors.class_id && <p className="form-error">{errors.class_id}</p>}
                                </div>
                                <label className="flex items-center gap-2 text-sm text-slate-700 pb-0.5">
                                    <input
                                        type="checkbox"
                                        checked={data.is_class_teacher}
                                        onChange={e => setData('is_class_teacher', e.target.checked)}
                                        className="w-4 h-4 rounded border-slate-300 text-blue-600"
                                    />
                                    Class teacher
                                </label>
                                <button type="submit" disabled={processing || !data.class_id} className="btn-primary">
                                    {processing ? 'Assigning…' : 'Assign'}
                                </button>
                            </div>
                            {errors.general && <p className="form-error mt-2">{errors.general}</p>}
                        </form>
                    </div>

                    {/* Portal account */}
                    <div className="card p-6">
                        <h3 className="font-semibold text-slate-800 mb-2">Portal Account</h3>
                        {teacher.user ? (
                            <dl className="space-y-3">
                                <InfoRow label="Email"      value={teacher.user.email} />
                                <InfoRow label="Status"     value={teacher.user.is_active ? 'Active' : 'Disabled'} />
                                <InfoRow label="Last login" value={teacher.user.last_login_at
                                    ? new Date(teacher.user.last_login_at).toLocaleString() : 'Never'} />
                            </dl>
                        ) : (
                            <p className="text-sm text-slate-500">No portal account linked.</p>
                        )}
                    </div>

                    {/* Danger zone */}
                    <div className="card p-6 border-red-100">
                        <h3 className="font-semibold text-red-700 mb-3">Danger Zone</h3>
                        <button onClick={() => setShowDelete(true)} className="btn-danger">
                            Remove teacher
                        </button>
                    </div>
                </div>

                <ConfirmModal
                    open={showDelete}
                    title="Remove teacher"
                    message={`Remove ${teacher.full_name}? Their portal account will be deactivated and class assignments cleared.`}
                    confirmLabel="Remove"
                    dangerous
                    onConfirm={() => router.delete(`/admin/teachers/${teacher.id}`, { onSuccess: () => router.visit('/admin/teachers') })}
                    onCancel={() => setShowDelete(false)}
                />
                <ConfirmModal
                    open={!!removeClass}
                    title="Remove class assignment"
                    message={`Remove ${teacher.full_name} from ${removeClass?.name}?`}
                    confirmLabel="Remove"
                    dangerous
                    onConfirm={confirmRemoveClass}
                    onCancel={() => setRemoveClass(null)}
                />
            </AdminLayout>
        </>
    )
}
