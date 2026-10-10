import { useForm, Head } from '@inertiajs/react'

export default function Login() {
    const { data, setData, post, processing, errors } = useForm({
        email:    '',
        password: '',
        remember: false,
    })

    const submit = (e) => {
        e.preventDefault()
        post('/login')
    }

    return (
        <>
            <Head title="Sign In" />
            <div className="min-h-screen flex items-center justify-center bg-slate-50 px-4">
                <div className="w-full max-w-sm">

                    {/* Logo */}
                    <div className="text-center mb-8">
                        <div className="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-blue-700 mb-4 shadow-md">
                            <span className="text-white font-bold text-xl">S</span>
                        </div>
                        <h1 className="text-2xl font-semibold text-slate-900">Sign in to SRMS</h1>
                        <p className="text-sm text-slate-500 mt-1">School Result Management System</p>
                    </div>

                    {/* Card */}
                    <div className="card p-6 shadow-md">
                        <form onSubmit={submit} className="space-y-4">
                            <div>
                                <label className="label" htmlFor="email">Email address</label>
                                <input
                                    id="email"
                                    type="email"
                                    autoComplete="email"
                                    autoFocus
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    className={`input ${errors.email ? 'input-error' : ''}`}
                                    placeholder="you@school.edu.ng"
                                />
                                {errors.email && <p className="form-error">{errors.email}</p>}
                            </div>

                            <div>
                                <label className="label" htmlFor="password">Password</label>
                                <input
                                    id="password"
                                    type="password"
                                    autoComplete="current-password"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    className={`input ${errors.password ? 'input-error' : ''}`}
                                    placeholder="••••••••"
                                />
                                {errors.password && <p className="form-error">{errors.password}</p>}
                            </div>

                            <div className="flex items-center gap-2">
                                <input
                                    id="remember"
                                    type="checkbox"
                                    checked={data.remember}
                                    onChange={(e) => setData('remember', e.target.checked)}
                                    className="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                />
                                <label htmlFor="remember" className="text-sm text-slate-600">
                                    Keep me signed in
                                </label>
                            </div>

                            <button
                                type="submit"
                                disabled={processing}
                                className="btn-primary w-full justify-center py-2.5 mt-2"
                            >
                                {processing ? (
                                    <span className="flex items-center gap-2">
                                        <svg className="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                                            <circle className="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" />
                                            <path className="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                                        </svg>
                                        Signing in…
                                    </span>
                                ) : 'Sign in'}
                            </button>
                        </form>
                    </div>

                    <p className="text-center text-xs text-slate-400 mt-6">
                        Contact your administrator if you cannot access your account.
                    </p>
                </div>
            </div>
        </>
    )
}
