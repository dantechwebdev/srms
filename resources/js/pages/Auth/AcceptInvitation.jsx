import { useForm, Head, Link } from '@inertiajs/react'

export default function AcceptInvitation({ token, invitation = null, invalidReason = null }) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        email: invitation?.email ?? '',
        password: '',
        password_confirmation: '',
    })

    const submit = (e) => {
        e.preventDefault()
        post(`/administrator-invitations/${token}`)
    }

    return (
        <>
            <Head title="Accept administrator invitation" />
            <div className="min-h-screen flex items-center justify-center bg-slate-50 px-4 py-10">
                <div className="w-full max-w-md">
                    <div className="text-center mb-8">
                        <div className="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-blue-700 mb-4 shadow-md">
                            <span className="text-white font-bold text-xl">S</span>
                        </div>
                        <h1 className="text-2xl font-semibold text-slate-900">
                            {invitation
                                ? `Administer the ${invitation.module_name} module`
                                : 'Administrator invitation'}
                        </h1>
                        <p className="text-sm text-slate-500 mt-1">
                            {invitation
                                ? `You've been invited to become an administrator of the ${invitation.module_name} module only. Set your name and password to accept. This link expires ${invitation.expires_at} and can be used once.`
                                : invalidReason}
                        </p>
                    </div>

                    {invitation ? (
                        <div className="card p-6 shadow-md">
                            <form onSubmit={submit} className="space-y-4">
                                {(errors.token || errors.general) && (
                                    <p className="form-error">{errors.token || errors.general}</p>
                                )}

                                <div>
                                    <label className="label" htmlFor="name">Your name</label>
                                    <input id="name" type="text" autoComplete="name" autoFocus
                                        value={data.name}
                                        onChange={(e) => setData('name', e.target.value)}
                                        className={`input ${errors.name ? 'input-error' : ''}`} />
                                    {errors.name && <p className="form-error">{errors.name}</p>}
                                </div>

                                <div>
                                    <label className="label" htmlFor="email">Invited email address</label>
                                    <input id="email" type="email" autoComplete="email" readOnly
                                        value={data.email}
                                        className={`input bg-slate-50 ${errors.email ? 'input-error' : ''}`} />
                                    {errors.email && <p className="form-error">{errors.email}</p>}
                                </div>

                                <div>
                                    <label className="label" htmlFor="password">Password</label>
                                    <input id="password" type="password" autoComplete="new-password"
                                        value={data.password}
                                        onChange={(e) => setData('password', e.target.value)}
                                        className={`input ${errors.password ? 'input-error' : ''}`} />
                                    {errors.password && <p className="form-error">{errors.password}</p>}
                                </div>

                                <div>
                                    <label className="label" htmlFor="password_confirmation">Confirm password</label>
                                    <input id="password_confirmation" type="password" autoComplete="new-password"
                                        value={data.password_confirmation}
                                        onChange={(e) => setData('password_confirmation', e.target.value)}
                                        className="input" />
                                </div>

                                <button type="submit" disabled={processing}
                                    className="btn-primary w-full justify-center py-2.5 mt-2">
                                    {processing ? 'Creating your account…' : `Accept and open the ${invitation.module_name} workspace`}
                                </button>
                            </form>
                        </div>
                    ) : (
                        <div className="card p-6 shadow-md text-center">
                            <p className="text-sm text-slate-500">
                                Ask an administrator of that module to send you a new invitation.
                            </p>
                        </div>
                    )}

                    <p className="text-center text-sm text-slate-500 mt-6">
                        Already have an account?{' '}
                        <Link href="/login" className="text-blue-700 hover:text-blue-800 font-medium">Sign in</Link>
                    </p>
                </div>
            </div>
        </>
    )
}
