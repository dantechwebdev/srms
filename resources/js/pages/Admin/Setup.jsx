import { Head, Link } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'

export default function Setup({ setup }) {
    const { steps, percent, complete, next_step } = setup

    return (
        <>
            <Head title="School Setup" />
            <AdminLayout title="School Setup">
                <div className="space-y-6 max-w-3xl">
                    <div className="card p-5">
                        <div className="flex items-center justify-between gap-4 mb-2">
                            <h3 className="font-semibold text-slate-800">
                                {complete ? 'Your school is set up 🎉' : 'Get your school running'}
                            </h3>
                            <span className="text-2xl font-bold text-blue-700">{percent}%</span>
                        </div>
                        <div className="w-full bg-slate-100 rounded-full h-3 overflow-hidden" role="progressbar"
                            aria-valuenow={percent} aria-valuemin="0" aria-valuemax="100">
                            <div className="bg-blue-700 h-full rounded-full transition-all" style={{ width: `${percent}%` }} />
                        </div>
                        <p className="text-sm text-slate-500 mt-3">
                            {complete
                                ? 'All required setup steps are done. You can revisit any step below to add more classes, subjects, teachers or students.'
                                : <>Next up: <strong className="text-slate-700">{next_step.label}</strong>. Work through the steps in order — each one unlocks the next part of the system.</>}
                        </p>
                    </div>

                    <ol className="space-y-3">
                        {steps.map((step, i) => {
                            const isNext = next_step && step.key === next_step.key
                            return (
                                <li key={step.key}
                                    className={`card p-5 flex gap-4 ${isNext ? 'border-2 border-blue-600' : ''} ${step.done ? 'opacity-90' : ''}`}>
                                    <div className={`w-9 h-9 rounded-full flex items-center justify-center shrink-0 font-bold text-sm
                                        ${step.done ? 'bg-green-100 text-green-700' : isNext ? 'bg-blue-700 text-white' : 'bg-slate-100 text-slate-500'}`}>
                                        {step.done ? '✓' : i + 1}
                                    </div>
                                    <div className="flex-1 min-w-0">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h4 className="font-semibold text-slate-800">{step.label}</h4>
                                            {step.optional && <span className="badge-gray">Optional</span>}
                                            {step.done && step.detail && <span className="badge-green">{step.detail}</span>}
                                            {isNext && <span className="badge-blue">Next step</span>}
                                        </div>
                                        <p className="text-sm text-slate-500 mt-1">{step.description}</p>
                                        <div className="flex flex-wrap gap-2 mt-3">
                                            <Link href={step.href} className={step.done ? 'btn-secondary text-sm' : 'btn-primary text-sm'}>
                                                {step.done ? 'Review / add more' : step.action}
                                            </Link>
                                            {step.secondary_href && !step.done && (
                                                <Link href={step.secondary_href} className="btn-secondary text-sm">
                                                    {step.secondary_action}
                                                </Link>
                                            )}
                                        </div>
                                    </div>
                                </li>
                            )
                        })}
                    </ol>

                    {complete && (
                        <div className="card p-5 flex flex-wrap items-center justify-between gap-3">
                            <p className="text-sm text-slate-600">Setup complete — head to the dashboard to run the term.</p>
                            <Link href="/admin/dashboard" className="btn-primary text-sm">Go to dashboard</Link>
                        </div>
                    )}
                </div>
            </AdminLayout>
        </>
    )
}
