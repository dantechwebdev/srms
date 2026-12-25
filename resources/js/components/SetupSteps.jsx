import { Link, router } from '@inertiajs/react'

const STATUS = {
    complete: { label: 'Complete', badge: 'badge-green', circle: 'bg-green-100 text-green-700', mark: '✓' },
    incomplete: { label: 'To do', badge: 'badge-blue', circle: 'bg-slate-100 text-slate-500', mark: null },
    blocked: { label: 'Blocked', badge: 'badge-gray', circle: 'bg-amber-100 text-amber-700', mark: '!' },
    'optional-skipped': { label: 'Skipped', badge: 'badge-gray', circle: 'bg-slate-100 text-slate-400', mark: '–' },
}

/**
 * Guided wizard step list shared by the super-admin and level-admin
 * setup pages. Status comes from the server (complete / incomplete /
 * blocked / optional-skipped); skipping an optional step POSTs to
 * `${skipBase}/steps/{key}/skip` and unskipping DELETEs the same URL —
 * both idempotent server-side, so a double click is harmless.
 * Completed steps keep a review/edit link so the wizard doubles as a
 * revisit index after setup is done.
 */
export default function SetupSteps({ steps, nextStep, skipBase }) {
    const skip = (step) => router.post(`${skipBase}/steps/${step.key}/skip`, {}, { preserveScroll: true })
    const unskip = (step) => router.delete(`${skipBase}/steps/${step.key}/skip`, { preserveScroll: true })

    return (
        <ol className="space-y-3">
            {steps.map((step, i) => {
                const status = STATUS[step.status] ?? STATUS.incomplete
                const isNext = nextStep && step.key === nextStep.key
                return (
                    <li key={step.key}
                        className={`card p-5 flex gap-4 ${isNext ? 'border-2 border-blue-600' : ''} ${step.status === 'optional-skipped' ? 'opacity-75' : ''}`}>
                        <div className={`w-9 h-9 rounded-full flex items-center justify-center shrink-0 font-bold text-sm ${isNext ? 'bg-blue-700 text-white' : status.circle}`}>
                            {status.mark ?? i + 1}
                        </div>
                        <div className="flex-1 min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h4 className="font-semibold text-slate-800">{step.label}</h4>
                                <span className={status.badge}>{status.label}</span>
                                {step.optional && <span className="badge-gray">Optional</span>}
                                {step.owner === 'central' && skipBase.startsWith('/level-admin') && (
                                    <span className="badge-gray">Central policy</span>
                                )}
                                {step.done && step.detail && <span className="badge-green">{step.detail}</span>}
                                {isNext && <span className="badge-blue">Resume here</span>}
                            </div>
                            <p className="text-sm text-slate-500 mt-1">{step.description}</p>
                            {step.status === 'blocked' && step.blocked_by_label && (
                                <p className="text-sm text-amber-700 mt-1">
                                    Blocked by: <strong>{step.blocked_by_label}</strong> — finish that step first.
                                </p>
                            )}
                            <div className="flex flex-wrap gap-2 mt-3">
                                {step.href ? (
                                    <Link href={step.href} className={step.done ? 'btn-secondary text-sm' : 'btn-primary text-sm'}>
                                        {step.done ? 'Review / edit' : step.action}
                                    </Link>
                                ) : (
                                    <span className="text-sm text-slate-400">{step.action}</span>
                                )}
                                {step.secondary_href && !step.done && (
                                    <Link href={step.secondary_href} className="btn-secondary text-sm">
                                        {step.secondary_action}
                                    </Link>
                                )}
                                {step.optional && step.status !== 'complete' && step.status !== 'optional-skipped' && (
                                    <button type="button" onClick={() => skip(step)} className="btn-secondary text-sm">
                                        Skip for now
                                    </button>
                                )}
                                {step.status === 'optional-skipped' && (
                                    <button type="button" onClick={() => unskip(step)} className="btn-secondary text-sm">
                                        Undo skip
                                    </button>
                                )}
                            </div>
                        </div>
                    </li>
                )
            })}
        </ol>
    )
}
