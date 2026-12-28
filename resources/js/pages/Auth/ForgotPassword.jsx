import { useForm, Head, Link, usePage } from '@inertiajs/react'

export default function ForgotPassword() {
    const { flash } = usePage().props
    const { data, setData, post, processing, errors } = useForm({
        identifier: '',
    })

    const submit = (e) => {
        e.preventDefault()
        post('/forgot-password')
    }

    return (
        <>
            <Head title="Forgot Password" />
            <div className="min-h-screen flex items-center justify-center bg-slate-50 px-4">
                <div className="w-full max-w-sm">
                    <div className="text-center mb-8">
                        <div className="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-blue-700 mb-4 shadow-md">
                            <span className="text-white font-bold text-xl">S</span>
                        </div>
                        <h1 className="text-2xl font-semibold text-slate-900">Forgot your password?</h1>
                        <p className="text-sm text-slate-500 mt-1">
                            Enter your email address or Login ID and we will email a reset link
                            to the address on file for your account.
                        </p>
                    </div>

                    <div className="card p-6 shadow-md">
                        {flash?.success && (
                            <p className="text-sm text-green-800 bg-green-50 border border-green-200 rounded-lg p-3 mb-4">
                                {flash.success}
                            </p>
                        )}
                        <form onSubmit={submit} className="space-y-4">
                            <div>
                                <label className="label" htmlFor="identifier">Email address or Login ID</label>
                                <input
                                    id="identifier"
                                    type="text"
                                    autoComplete="username"
                                    autoFocus
                                    value={data.identifier}
                                    onChange={(e) => setData('identifier', e.target.value)}
                                    className={`input ${errors.identifier ? 'input-error' : ''}`}
                                    placeholder="admin@school.edu.ng or SRM-TCH-ABC12345"
                                />
                                {errors.identifier && <p className="form-error">{errors.identifier}</p>}
                            </div>

                            <button type="submit" disabled={processing} className="btn-primary w-full justify-center py-2.5 mt-2">
                                {processing ? 'Sending…' : 'Email me a reset link'}
                            </button>
                        </form>
                    </div>

                    <p className="text-center text-sm text-slate-500 mt-6">
                        Remembered it?{' '}
                        <Link href="/login" className="text-blue-700 hover:text-blue-800 font-medium">
                            Back to sign in
                        </Link>
                    </p>
                    <p className="text-center text-xs text-slate-400 mt-3">
                        No email address on file for your account? Contact your administrator to reset your password.
                    </p>
                </div>
            </div>
        </>
    )
}
