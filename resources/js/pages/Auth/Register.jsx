import { useForm, Head, Link } from '@inertiajs/react'

export default function Register({ levels = [] }) {
    const { data, setData, post, processing, errors } = useForm({
        school_name: '',
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        level_code: '',
    })

    const submit = (e) => {
        e.preventDefault()
        post('/register')
    }

    return (
        <>
            <Head title="Register your school level" />
            <div className="min-h-screen flex items-center justify-center bg-slate-50 px-4 py-10">
                <div className="w-full max-w-md">
                    <div className="text-center mb-8">
                        <div className="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-blue-700 mb-4 shadow-md">
                            <span className="text-white font-bold text-xl">S</span>
                        </div>
                        <h1 className="text-2xl font-semibold text-slate-900">Register as an administrator</h1>
                        <p className="text-sm text-slate-500 mt-1">
                            One registration establishes exactly one school level — Nursery, Primary or
                            Secondary (JSS + SSS). Other levels are registered separately by their own
                            administrators.
                        </p>
                    </div>

                    <div className="card p-6 shadow-md">
                        <form onSubmit={submit} className="space-y-4">
                            <div>
                                <label className="label" htmlFor="school_name">School name</label>
                                <input id="school_name" type="text" autoComplete="organization" autoFocus
                                    value={data.school_name}
                                    onChange={(e) => setData('school_name', e.target.value)}
                                    className={`input ${errors.school_name ? 'input-error' : ''}`}
                                    placeholder="e.g. Sunrise International School" />
                                {errors.school_name && <p className="form-error">{errors.school_name}</p>}
                            </div>

                            <fieldset>
                                <legend className="label">Your school level (choose one)</legend>
                                <div className="grid grid-cols-3 gap-2" role="radiogroup" aria-label="School level">
                                    {levels.map((level) => (
                                        <button
                                            key={level.code}
                                            type="button"
                                            role="radio"
                                            aria-checked={data.level_code === level.code}
                                            disabled={level.initialized}
                                            onClick={() => setData('level_code', level.code)}
                                            className={`rounded-lg border px-2 py-3 text-center text-sm font-medium transition ${
                                                data.level_code === level.code
                                                    ? 'border-blue-700 bg-blue-50 text-blue-900'
                                                    : 'border-slate-300 text-slate-700 hover:border-slate-400'
                                            } ${level.initialized ? 'opacity-50 cursor-not-allowed' : ''}`}
                                        >
                                            {level.name}
                                            <span className="block text-xs font-normal text-slate-500 mt-0.5">
                                                {level.initialized ? 'Already registered' : level.learner_term_plural}
                                            </span>
                                        </button>
                                    ))}
                                </div>
                                {errors.level_code && <p className="form-error">{errors.level_code}</p>}
                                <p className="text-xs text-slate-500 mt-2">
                                    Already-registered levels add administrators from inside their own
                                    workspace — ask an existing administrator of that level.
                                </p>
                            </fieldset>

                            <div>
                                <label className="label" htmlFor="name">Your name</label>
                                <input id="name" type="text" autoComplete="name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    className={`input ${errors.name ? 'input-error' : ''}`} />
                                {errors.name && <p className="form-error">{errors.name}</p>}
                            </div>

                            <div>
                                <label className="label" htmlFor="email">Email address</label>
                                <input id="email" type="email" autoComplete="email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    className={`input ${errors.email ? 'input-error' : ''}`}
                                    placeholder="admin@school.edu.ng" />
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

                            <button type="submit" disabled={processing || !data.level_code}
                                className="btn-primary w-full justify-center py-2.5 mt-2">
                                {processing ? 'Creating your workspace…' : 'Create my level workspace'}
                            </button>
                        </form>
                    </div>

                    <p className="text-center text-sm text-slate-500 mt-6">
                        Already registered?{' '}
                        <Link href="/login" className="text-blue-700 hover:text-blue-800 font-medium">Sign in</Link>
                    </p>
                </div>
            </div>
        </>
    )
}
