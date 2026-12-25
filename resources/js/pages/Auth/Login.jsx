import { useForm, Head } from '@inertiajs/react'

export default function Login() {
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
            <div className="srms-auth min-h-screen grid lg:grid-cols-[1.05fr_.95fr]">
                <section className="srms-auth-story relative hidden overflow-hidden lg:flex lg:flex-col lg:justify-between p-12 xl:p-16">
                    <div className="relative z-10 flex items-center gap-3">
                        <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-teal-400 text-xl font-black text-slate-950 shadow-lg">S</div>
                        <div><p className="font-bold tracking-wide text-white">SRMS</p><p className="text-xs text-teal-100/70">School operations, in one place</p></div>
                    </div>
                    <div className="relative z-10 max-w-xl pb-10">
                        <p className="mb-5 text-xs font-bold uppercase tracking-[.22em] text-teal-200">A clearer school day</p>
                        <h1 className="text-5xl font-semibold leading-[1.08] tracking-tight text-white xl:text-6xl">The whole school, <span className="text-teal-300">working in rhythm.</span></h1>
                        <p className="mt-6 max-w-lg text-base leading-8 text-slate-300">Bring admissions, people, academics, attendance and reporting into one dependable workspace.</p>
                        <div className="mt-10 grid max-w-lg grid-cols-3 gap-3">
                            {[['01','People'],['02','Academics'],['03','Progress']].map(([n,label]) => <div key={n} className="border-t border-white/20 pt-3"><p className="text-xs font-bold text-teal-300">{n}</p><p className="mt-1 text-sm font-medium text-slate-200">{label}</p></div>)}
                        </div>
                    </div>
                    <p className="relative z-10 text-xs text-slate-400">A thoughtful workspace for the people who make schools work.</p>
                    <div className="srms-auth-orb srms-auth-orb-one" />
                    <div className="srms-auth-orb srms-auth-orb-two" />
                </section>

                <section className="flex min-h-screen items-center justify-center bg-[#f5f8f8] px-5 py-12 sm:px-8">
                    <div className="w-full max-w-md">
                        <div className="mb-9 lg:hidden">
                            <div className="mb-5 flex h-11 w-11 items-center justify-center rounded-2xl bg-teal-700 text-xl font-black text-white">S</div>
                            <p className="text-xs font-bold uppercase tracking-[.18em] text-teal-700">SRMS · School workspace</p>
                        </div>
                        <div className="mb-8">
                            <p className="text-xs font-bold uppercase tracking-[.16em] text-teal-700">Welcome back</p>
                            <h2 className="mt-2 text-3xl font-semibold tracking-tight text-slate-900">Sign in to your school</h2>
                            <p className="mt-2 text-sm leading-6 text-slate-500">Use the email address or login ID issued by your school administrator.</p>
                        </div>

                        <div className="srms-auth-card rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xl shadow-slate-900/[.045] sm:p-8">
                            <form onSubmit={submit} className="space-y-5">
                                <div>
                                    <label className="label" htmlFor="identifier">Email address or Login ID</label>
                                    <input id="identifier" type="text" autoComplete="username" autoFocus value={data.identifier}
                                        onChange={(e) => setData('identifier', e.target.value)}
                                        className={`input ${errors.identifier ? 'input-error' : ''}`}
                                        placeholder="admin@school.edu.ng or SRM-TCH-ABC12345" />
                                    {errors.identifier && <p className="form-error">{errors.identifier}</p>}
                                </div>
                                <div>
                                    <div className="mb-1 flex items-center justify-between"><label className="label mb-0" htmlFor="password">Password</label></div>
                                    <input id="password" type="password" autoComplete="current-password" value={data.password}
                                        onChange={(e) => setData('password', e.target.value)}
                                        className={`input ${errors.password ? 'input-error' : ''}`} placeholder="Enter your password" />
                                    {errors.password && <p className="form-error">{errors.password}</p>}
                                </div>
                                <label htmlFor="remember" className="flex cursor-pointer items-center gap-2.5 text-sm text-slate-600">
                                    <input id="remember" type="checkbox" checked={data.remember} onChange={(e) => setData('remember', e.target.checked)}
                                        className="h-4 w-4 rounded border-slate-300 text-teal-700 focus:ring-teal-600" />
                                    Keep me signed in
                                </label>
                                <button type="submit" disabled={processing} className="btn-primary mt-2 flex w-full items-center justify-center py-3">
                                    {processing ? 'Signing in…' : 'Continue to workspace'}
                                </button>
                            </form>
                        </div>
                        <p className="mt-6 text-center text-xs leading-5 text-slate-400">Having trouble signing in? Contact your school administrator.</p>
                    </div>
                </section>
            </div>
        </>
    )
}
