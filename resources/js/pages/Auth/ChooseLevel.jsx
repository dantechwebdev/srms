import { useForm, Head } from '@inertiajs/react'

export default function ChooseLevel({ levels = [] }) {
    const { data, setData, post, processing, errors } = useForm({ level_code: '' })

    const submit = (e) => {
        e.preventDefault()
        post('/choose-level')
    }

    return (
        <>
            <Head title="Choose your school level" />
            <div className="min-h-screen flex items-center justify-center bg-slate-50 px-4 py-10">
                <div className="w-full max-w-md">
                    <div className="text-center mb-8">
                        <div className="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-blue-700 mb-4 shadow-md">
                            <span className="text-white font-bold text-xl">S</span>
                        </div>
                        <h1 className="text-2xl font-semibold text-slate-900">Choose your school level</h1>
                        <p className="text-sm text-slate-500 mt-1">
                            Your administrator account was issued without a level. Choose exactly one —
                            Nursery, Primary or Secondary (JSS + SSS). The level you choose is locked to
                            your account and loads your workspace; it cannot be changed later.
                        </p>
                    </div>

                    <div className="card p-6 shadow-md">
                        <form onSubmit={submit} className="space-y-4">
                            <fieldset>
                                <legend className="label">Your school level (choose one)</legend>
                                <div className="space-y-2" role="radiogroup" aria-label="School level">
                                    {levels.map((level) => (
                                        <button
                                            key={level.code}
                                            type="button"
                                            role="radio"
                                            aria-checked={data.level_code === level.code}
                                            onClick={() => setData('level_code', level.code)}
                                            className={`w-full rounded-lg border px-4 py-3 text-left transition ${
                                                data.level_code === level.code
                                                    ? 'border-blue-700 bg-blue-50'
                                                    : 'border-slate-200 bg-white hover:border-slate-300'
                                            }`}
                                        >
                                            <span className="block text-sm font-semibold text-slate-900">{level.name}</span>
                                            <span className="block text-xs text-slate-500 mt-0.5">
                                                {level.initialized
                                                    ? `Join the existing ${level.name} workspace as an administrator (${level.learner_term_plural}).`
                                                    : `Set up the ${level.name} workspace (${level.learner_term_plural}).`}
                                            </span>
                                        </button>
                                    ))}
                                </div>
                                {errors.level_code && <p className="form-error">{errors.level_code}</p>}
                            </fieldset>

                            <button
                                type="submit"
                                disabled={processing || !data.level_code}
                                className="btn-primary w-full disabled:opacity-50"
                            >
                                {processing ? 'Setting up…' : 'Lock this level to my account'}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </>
    )
}
