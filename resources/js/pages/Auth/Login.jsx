import { useForm, Head, Link, usePage } from '@inertiajs/react'
import ServiceStatusBanner from '../../components/ServiceStatusBanner'

export default function Login() {
    const { flash } = usePage().props
    const { data, setData, post, processing, errors } = useForm({
        identifier: '',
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
                    <div className="text-center mb-8">
                        <div className="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-blue-700 mb-4 shadow-md">
                            <span className="text-white font-bold text-xl">S</span>
                        </div>
                        <h1 className="text-2xl font-semibold text-slate-900">Sign in to SRMS</h1>
                        <p className="text-sm text-slate-500 mt-1">School Result Management System</p>
                    </div>

                    <ServiceStatusBanner className="mb-4" />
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

                            <div className="flex items-center justify-between gap-2">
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
                                <Link href="/forgot-password" className="text-sm text-blue-700 hover:text-blue-800 font-medium">
                                    Forgot password?
                                </Link>
                            </div>

                            <button type="submit" disabled={processing} className="btn-primary w-full justify-center py-2.5 mt-2">
                                {processing ? 'Signing in…' : 'Sign in'}
                            </button>
                        </form>
                    </div>

                    <p className="text-center text-sm text-slate-500 mt-6">
                        Setting up a school level?{' '}
                        <Link href="/register" className="text-blue-700 hover:text-blue-800 font-medium">
                            Register as its administrator
                        </Link>
                    </p>
                    <p className="text-center text-xs text-slate-400 mt-3">
                        Contact your level administrator if you cannot access your account.
                    </p>
                </div>
            </div>
        </>
    )
}
