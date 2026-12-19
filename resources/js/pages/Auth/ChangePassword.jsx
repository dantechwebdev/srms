import { useForm, Head } from '@inertiajs/react'

export default function ChangePassword({ requiresRecovery = true }) {
    const { data, setData, post, processing, errors } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
        recovery_method: 'email',
        recovery_contact: '',
    })

    const submit = (e) => {
        e.preventDefault()
        post('/change-password')
    }

    return (
        <>
            <Head title="Activate Account" />
            <div className="min-h-screen flex items-center justify-center bg-slate-50 px-4 py-10">
                <div className="w-full max-w-sm">
                    <div className="text-center mb-8">
                        <div className="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-amber-500 mb-4 shadow-md">
                            <svg className="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2}
                                    d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                            </svg>
                        </div>
                        <h1 className="text-2xl font-semibold text-slate-900">Activate your account</h1>
                        <p className="text-sm text-slate-500 mt-1">
                            Set your personal password before entering the school portal.
                        </p>
                    </div>

                    <div className="card p-6 shadow-md">
                        <form onSubmit={submit} className="space-y-4">
                            <div>
                                <label className="label" htmlFor="current_password">Temporary password</label>
                                <input
                                    id="current_password"
                                    type="password"
                                    value={data.current_password}
                                    onChange={(e) => setData('current_password', e.target.value)}
                                    className={`input ${errors.current_password ? 'input-error' : ''}`}
                                    autoFocus
                                    autoComplete="current-password"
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
                                    autoComplete="new-password"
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
                                    autoComplete="new-password"
                                />
                                {errors.password_confirmation && <p className="form-error">{errors.password_confirmation}</p>}
                            </div>

                            {requiresRecovery && (
                                <div className="border-t border-slate-200 pt-4 space-y-3">
                                    <div>
                                        <h2 className="text-sm font-semibold text-slate-800">Account recovery</h2>
                                        <p className="text-xs text-slate-500 mt-1">
                                            Choose an email address or phone number to use if you ever need to recover this account.
                                        </p>
                                    </div>

                                    <div>
                                        <label className="label" htmlFor="recovery_method">Recovery method</label>
                                        <select
                                            id="recovery_method"
                                            value={data.recovery_method}
                                            onChange={(e) => {
                                                setData('recovery_method', e.target.value)
                                                setData('recovery_contact', '')
                                            }}
                                            className={`input ${errors.recovery_method ? 'input-error' : ''}`}
                                        >
                                            <option value="email">Email address</option>
                                            <option value="phone">Phone number</option>
                                        </select>
                                        {errors.recovery_method && <p className="form-error">{errors.recovery_method}</p>}
                                    </div>

                                    <div>
                                        <label className="label" htmlFor="recovery_contact">
                                            {data.recovery_method === 'email' ? 'Recovery email' : 'Recovery phone'}
                                        </label>
                                        <input
                                            id="recovery_contact"
                                            type={data.recovery_method === 'email' ? 'email' : 'tel'}
                                            value={data.recovery_contact}
                                            onChange={(e) => setData('recovery_contact', e.target.value)}
                                            className={`input ${errors.recovery_contact ? 'input-error' : ''}`}
                                            placeholder={data.recovery_method === 'email' ? 'you@example.com' : '+234 800 000 0000'}
                                            autoComplete={data.recovery_method === 'email' ? 'email' : 'tel'}
                                        />
                                        {errors.recovery_contact && <p className="form-error">{errors.recovery_contact}</p>}
                                    </div>

                                    <p className="text-xs text-amber-700 bg-amber-50 rounded-lg p-3">
                                        Recovery contact verification is not enabled yet. Your contact will be saved as unverified.
                                    </p>
                                </div>
                            )}

                            <button
                                type="submit"
                                disabled={processing}
                                className="btn-primary w-full justify-center py-2.5 mt-2"
                            >
                                {processing ? 'Saving…' : 'Activate account and continue'}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </>
    )
}
