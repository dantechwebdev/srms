import { Head, router, useForm } from '@inertiajs/react'
import AdminLayout from '../../../components/layout/AdminLayout'

export default function AdministratorsIndex({ schoolLevel, administrators = [], pendingInvitations = [] }) {
    const form = useForm({ name: '', email: '' })
    const inviteForm = useForm({ email: '' })

    const submitInvite = (e) => {
        e.preventDefault()
        inviteForm.post('/admin/administrators/invitations', {
            onSuccess: () => inviteForm.reset(),
        })
    }

    const submit = (e) => {
        e.preventDefault()
        form.post('/admin/administrators', {
            onSuccess: () => form.reset(),
        })
    }

    return (
        <>
            <Head title={`${schoolLevel?.name ?? ''} Administrators`} />
            <AdminLayout title="Administrators">
                <div className="mx-auto max-w-5xl space-y-6">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">{schoolLevel?.name} administrators</h2>
                            <p className="page-subtitle">
                                Everyone here administers the {schoolLevel?.name} module only. Additional
                                administrators are provisioned inside this workspace; other levels are
                                registered separately by their own administrators.
                            </p>
                        </div>
                    </div>

                    <section className="card p-6">
                        <div className="overflow-x-auto">
                            <table className="table w-full">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Login ID</th>
                                        <th>Email</th>
                                        <th>Status</th>
                                        <th>Last sign-in</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {administrators.map((admin) => (
                                        <tr key={admin.id}>
                                            <td>
                                                {admin.name}
                                                {admin.is_you && <span className="badge-gray ml-2">You</span>}
                                            </td>
                                            <td className="font-mono text-sm">{admin.login_id ?? '—'}</td>
                                            <td>{admin.email ?? '—'}</td>
                                            <td>{admin.is_active ? 'Active' : 'Inactive'}</td>
                                            <td>{admin.last_login_at ?? 'Never'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section className="card p-6">
                        <h3 className="font-semibold text-slate-900">
                            Invite a {schoolLevel?.name} administrator by email
                        </h3>
                        <p className="mt-1 text-sm text-slate-500">
                            They receive a single-use accept link (expires in 72 hours) and set their own
                            name and password. Their access is limited to the {schoolLevel?.name} module.
                        </p>
                        <form onSubmit={submitInvite} className="mt-5 flex flex-col gap-4 sm:flex-row sm:items-end">
                            <div className="flex-1">
                                <label className="label" htmlFor="invite-email">Email address</label>
                                <input id="invite-email" type="email" value={inviteForm.data.email}
                                    onChange={(e) => inviteForm.setData('email', e.target.value)}
                                    className={`input ${inviteForm.errors.email ? 'input-error' : ''}`}
                                    placeholder="admin@school.edu.ng" />
                                {inviteForm.errors.email && <p className="form-error">{inviteForm.errors.email}</p>}
                            </div>
                            <button type="submit" disabled={inviteForm.processing} className="btn-primary">
                                {inviteForm.processing ? 'Sending…' : 'Send invitation'}
                            </button>
                        </form>

                        {pendingInvitations.length > 0 && (
                            <div className="mt-6 overflow-x-auto">
                                <h4 className="text-sm font-semibold text-slate-900">Pending invitations</h4>
                                <table className="table mt-3 w-full">
                                    <thead>
                                        <tr>
                                            <th>Email</th>
                                            <th>Invited by</th>
                                            <th>Expires</th>
                                            <th>Last sent</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {pendingInvitations.map((invitation) => (
                                            <tr key={invitation.id}>
                                                <td>{invitation.email}</td>
                                                <td>{invitation.invited_by ?? '—'}</td>
                                                <td>{invitation.expires_at}</td>
                                                <td>{invitation.last_sent_at ?? 'Not sent yet'}</td>
                                                <td>
                                                    <div className="flex justify-end gap-2">
                                                        <button type="button" className="btn-secondary"
                                                            onClick={() => router.post(`/admin/administrators/invitations/${invitation.id}/resend`)}>
                                                            Resend
                                                        </button>
                                                        <button type="button" className="btn-secondary"
                                                            onClick={() => router.delete(`/admin/administrators/invitations/${invitation.id}`)}>
                                                            Revoke
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </section>

                    <section className="card p-6">
                        <h3 className="font-semibold text-slate-900">
                            Add a {schoolLevel?.name} administrator directly
                        </h3>
                        <p className="mt-1 text-sm text-slate-500">
                            They receive a Login ID and a one-time temporary password, shown once after
                            creation, and must change it on first sign-in. Their access is limited to the{' '}
                            {schoolLevel?.name} module.
                        </p>
                        <form onSubmit={submit} className="mt-5 grid gap-4 sm:grid-cols-2">
                            <div>
                                <label className="label" htmlFor="admin-name">Full name</label>
                                <input id="admin-name" type="text" value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    className={`input ${form.errors.name ? 'input-error' : ''}`} />
                                {form.errors.name && <p className="form-error">{form.errors.name}</p>}
                            </div>
                            <div>
                                <label className="label" htmlFor="admin-email">Email (optional)</label>
                                <input id="admin-email" type="email" value={form.data.email}
                                    onChange={(e) => form.setData('email', e.target.value)}
                                    className={`input ${form.errors.email ? 'input-error' : ''}`} />
                                {form.errors.email && <p className="form-error">{form.errors.email}</p>}
                            </div>
                            <div className="sm:col-span-2">
                                <button type="submit" disabled={form.processing} className="btn-primary">
                                    {form.processing ? 'Creating…' : 'Create administrator'}
                                </button>
                            </div>
                        </form>
                    </section>
                </div>
            </AdminLayout>
        </>
    )
}
