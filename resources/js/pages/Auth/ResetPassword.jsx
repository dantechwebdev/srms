import { useForm, Head, Link } from '@inertiajs/react'

export default function ResetPassword({ token, email = '' }) {
    const { data, setData, post, processing, errors } = useForm({
        token,
        email,
        password: '',
        password_confirmation: '',
    })

    const submit = (e) => {
        e.preventDefault()
        post('/reset-password')
    }

    return (
        <>
            <Head title="Reset Password" />
            <div className="min-h-screen flex items-center justify-center bg-slate-50 px-4 py-10">
                <div className="w-full max-w-sm">
                    <div className="text-center mb-8">
                        <div className="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-blue-700 mb-4 shadow-md">
                            <span className="text-white font-bold text-xl">S</span>
                        </div>
                        <h1 className="text-2xl font-semibold text-slate-900">Choose a new password</h1>
                        <p className="text-sm text-slate-500 mt-1">
                            Set a new password for your SRMS account.
                        </p>
                    </div>

                    <div className="card p-6 shadow-md">
                        <form onSubmit={submit} className="space-y-4">
                            <div>
                                <label className="label" htmlFor="email">Email address</label>
                                <input
                                    id="email"
                                    type="email"
                                    autoComplete="email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    className={`input ${errors.email ? 'input-error' : ''}`}
                                />
                                {errors.email && <p className="form-error">{errors.email}</p>}
                            </div>

                            <div>
                                <label className="label" htmlFor="password">New password</label>
                                <input
                                    id="password"
                                    type="password"
                                    autoComplete="new-password"
                                    autoFocus
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    className={`input ${errors.password ? 'input-error' : ''}`}
                                />
                                {errors.password && <p className="form-error">{errors.password}</p>}
                                <p className="text-xs text-slate-400 mt-1">
                                    At least 8 characters with upper, lower, and a number.
                                </p>
                            </div>

                            <div>
                                <label className="label" htmlFor="password_confirmation">Confirm new password</label>
                                <input
                                    id="password_confirmation"
                                    type="password"
                                    autoComplete="new-password"
                                    value={data.password_confirmation}
                                    onChange={(e) => setData('password_confirmation', e.target.value)}
                                    className={`input ${errors.password_confirmation ? 'input-error' : ''}`}
                                />
                                {errors.password_confirmation && <p className="form-error">{errors.password_confirmation}</p>}
                            </div>

                            <button type="submit" disabled={processing} className="btn-primary w-full justify-center py-2.5 mt-2">
                                {processing ? 'Resetting…' : 'Reset password'}
                            </button>
                        </form>
                    </div>

                    <p className="text-center text-sm text-slate-500 mt-6">
                        Link expired?{' '}
                        <Link href="/forgot-password" className="text-blue-700 hover:text-blue-800 font-medium">
                            Request a new one
                        </Link>
                    </p>
                </div>
            </div>
        </>
    )
}
