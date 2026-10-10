import { useForm, Head } from '@inertiajs/react'

export default function ChangePassword() {
    const { data, setData, post, processing, errors } = useForm({
        current_password:      '',
        password:              '',
        password_confirmation: '',
    })

    const submit = (e) => {
        e.preventDefault()
        post('/change-password')
    }

    return (
        <>
            <Head title="Change Password" />
            <div className="min-h-screen flex items-center justify-center bg-slate-50 px-4">
                <div className="w-full max-w-sm">
                    <div className="text-center mb-8">
                        <div className="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-amber-500 mb-4 shadow-md">
                            <svg className="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2}
                                    d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                            </svg>
                        </div>
                        <h1 className="text-2xl font-semibold text-slate-900">Set a new password</h1>
                        <p className="text-sm text-slate-500 mt-1">
                            Your account requires a password change before you can continue.
                        </p>
                    </div>

                    <div className="card p-6 shadow-md">
                        <form onSubmit={submit} className="space-y-4">
                            <div>
                                <label className="label" htmlFor="current_password">Current password</label>
                                <input
                                    id="current_password"
                                    type="password"
                                    value={data.current_password}
                                    onChange={(e) => setData('current_password', e.target.value)}
                                    className={`input ${errors.current_password ? 'input-error' : ''}`}
                                    autoFocus
                                />
                                {errors.current_password && <p className="form-error">{errors.current_password}</p>}
                            </div>

                            <div>
                                <label className="label" htmlFor="password">New password</label>
                                <input
                                    id="password"
                                    type="password"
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
                                    value={data.password_confirmation}
                                    onChange={(e) => setData('password_confirmation', e.target.value)}
                                    className={`input ${errors.password_confirmation ? 'input-error' : ''}`}
                                />
                                {errors.password_confirmation && <p className="form-error">{errors.password_confirmation}</p>}
                            </div>

                            <button
                                type="submit"
                                disabled={processing}
                                className="btn-primary w-full justify-center py-2.5 mt-2"
                            >
                                {processing ? 'Saving…' : 'Set password and continue'}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </>
    )
}
