import { Head, Link, router } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { ConfirmModal } from '../../components/ui'
import { useLearnerTerms } from '../../hooks/useLabels'

export default function PinSession({ session, pins, plainPins = [] }) {
    const plainByStudent = Object.fromEntries(plainPins.map(p => [p.student_id, p.pin]))
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const [revokeAll, setRevokeAll] = useState(false)
    const [revokeTarget, setRevoke] = useState(null)

    const used    = pins.filter(p => p.used_at).length
    const revoked = pins.filter(p => p.is_revoked).length
    const active  = pins.filter(p => !p.is_revoked).length

    return (
        <>
            <Head title={`PINs — ${session.name}`} />
            <AdminLayout title="Session PINs">
                <div className="max-w-3xl space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">{session.name}</h2>
                            <p className="page-subtitle">{session.class?.name} · {pins.length} PINs total</p>
                        </div>
                        <div className="flex gap-3">
                            <Link href="/admin/pins" className="btn-secondary">← All Sessions</Link>
                            <button onClick={() => setRevokeAll(true)} className="btn-danger" disabled={active === 0}>
                                Revoke All Active
                            </button>
                        </div>
                    </div>

                    <div className="grid grid-cols-3 gap-4">
                        <div className="card p-4 text-center">
                            <p className="text-2xl font-bold text-green-700">{active}</p>
                            <p className="text-xs text-slate-500">Active PINs</p>
                        </div>
                        <div className="card p-4 text-center">
                            <p className="text-2xl font-bold text-blue-700">{used}</p>
                            <p className="text-xs text-slate-500">Used</p>
                        </div>
                        <div className="card p-4 text-center">
                            <p className="text-2xl font-bold text-red-600">{revoked}</p>
                            <p className="text-xs text-slate-500">Revoked</p>
                        </div>
                    </div>

                    <div className="card overflow-hidden">
                        <table className="table">
                            <thead>
                                <tr>
                                    <th>{learnerLabel}</th>
                                    <th className="text-center">PIN</th>
                                    <th className="text-center">Status</th>
                                    <th>Used at</th>
                                    <th className="text-center">Uses / Failed</th>
                                    <th>Expires</th>
                                    <th className="text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {pins.map(pin => (
                                    <tr key={pin.id} className={pin.is_revoked ? 'opacity-50' : ''}>
                                        <td>
                                            <p className="font-medium text-slate-800">{pin.student?.full_name}</p>
                                            <p className="text-xs text-slate-400 font-mono">{pin.student?.admission_number}</p>
                                        </td>
                                        <td className="text-center">
                                            <code className="text-sm bg-slate-100 text-slate-700 px-2 py-0.5 rounded font-mono tracking-widest">
                                                {pin.is_revoked ? '••••••••' : (plainByStudent[pin.student_id] ?? '•••••••• (hashed)')}
                                            </code>
                                        </td>
                                        <td className="text-center">
                                            {pin.is_revoked
                                                ? <span className="badge-red">Revoked</span>
                                                : pin.used_at
                                                    ? <span className="badge-blue">Used</span>
                                                    : <span className="badge-green">Active</span>
                                            }
                                        </td>
                                        <td className="text-xs text-slate-500">
                                            {pin.used_at ? new Date(pin.used_at).toLocaleString() : '—'}
                                        </td>
                                        <td className="text-center text-xs text-slate-500">{pin.use_count ?? 0} / {pin.failed_attempts ?? 0}</td>
                                        <td className="text-xs text-slate-500">{pin.expires_at ? new Date(pin.expires_at).toLocaleDateString() : '—'}</td>
                                        <td className="text-right">
                                            {!pin.is_revoked && (<>
                                                <button onClick={() => router.post(`/admin/pins/${pin.id}/replace`)} className="btn-ghost px-2 py-1 text-xs">
                                                    Replace
                                                </button>
                                                <button onClick={() => setRevoke(pin)} className="btn-ghost px-2 py-1 text-xs text-red-600">
                                                    Revoke
                                                </button>
                                            </>)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>

                <ConfirmModal
                    open={revokeAll}
                    title="Revoke all active PINs"
                    message={`Revoke all ${active} active PINs for "${session.name}"? ${learnerLabels} will no longer be able to access their report cards with existing PINs.`}
                    confirmLabel="Revoke All"
                    dangerous
                    onConfirm={() => router.post(`/admin/pins/sessions/${session.id}/revoke-all`, {}, { onSuccess: () => setRevokeAll(false) })}
                    onCancel={() => setRevokeAll(false)}
                />
                <ConfirmModal
                    open={!!revokeTarget}
                    title="Revoke PIN"
                    message={`Revoke the PIN for ${revokeTarget?.student?.full_name}?`}
                    confirmLabel="Revoke"
                    dangerous
                    onConfirm={() => router.post(`/admin/pins/${revokeTarget.id}/revoke`, {}, { onSuccess: () => setRevoke(null) })}
                    onCancel={() => setRevoke(null)}
                />
            </AdminLayout>
        </>
    )
}
