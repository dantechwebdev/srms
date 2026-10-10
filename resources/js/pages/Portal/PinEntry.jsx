import { Head, useForm } from '@inertiajs/react'

export default function PinEntry() {
    const { data, setData, post, processing, errors } = useForm({ pin: '' })

    const submit = e => {
        e.preventDefault()
        post('/portal/pin/verify')
    }

    return (
        <>
            <Head title="View Report Card" />
            <div className="min-h-screen flex items-center justify-center bg-slate-50 px-4">
                <div className="w-full max-w-sm">
                    {/* Logo / branding */}
                    <div className="text-center mb-8">
                        <div className="inline-flex items-center justify-center w-14 h-14 rounded-2xl bg-blue-700 mb-4 shadow-md">
                            <svg className="w-7 h-7 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2}
                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                        </div>
                        <h1 className="text-2xl font-semibold text-slate-900">View Your Report Card</h1>
                        <p className="text-sm text-slate-500 mt-1">
                            Enter the PIN provided by your school to access your results.
                        </p>
                    </div>

                    <div className="card p-6 shadow-md">
                        <form onSubmit={submit} className="space-y-4">
                            <div>
                                <label className="label" htmlFor="pin">Report Card PIN</label>
                                <input
                                    id="pin"
                                    type="text"
                                    autoComplete="off"
                                    autoFocus
                                    spellCheck={false}
                                    value={data.pin}
                                    onChange={e => setData('pin', e.target.value.toUpperCase())}
                                    className={`input text-center text-xl font-mono tracking-widest uppercase
                                        ${errors.pin ? 'input-error' : ''}`}
                                    placeholder="XXXXXXXX"
                                    maxLength={20}
                                />
                                {errors.pin && <p className="form-error">{errors.pin}</p>}
                            </div>

                            <button
                                type="submit"
                                disabled={processing || !data.pin}
                                className="btn-primary w-full justify-center py-2.5"
                            >
                                {processing ? 'Verifying…' : 'View Report Card'}
                            </button>
                        </form>
                    </div>

                    <p className="text-center text-xs text-slate-400 mt-6">
                        PINs are provided by your school administration.
                        Contact your class teacher if you have not received yours.
                    </p>
                </div>
            </div>
        </>
    )
}
