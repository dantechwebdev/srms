import { Link } from '@inertiajs/react'

/**
 * Role-scoped guidance panel: turns existing real dashboard alerts into
 * one clear next action, without inventing work or bypassing permissions.
 */
export default function GuidanceCard({ items = [], stage = null, title = 'Recommended next step' }) {
    const ordered = [...items].filter(item => item && (item.text || item.label))
        .sort((a, b) => {
            const rank = { critical: 0, danger: 0, warning: 1, urgent: 1, info: 2, success: 3 }
            return (rank[a.level] ?? 2) - (rank[b.level] ?? 2)
        })
    const next = ordered[0]
    const remaining = Math.max(0, ordered.length - 1)

    return (
        <section className="rounded-xl border border-blue-200 bg-blue-50/70 p-5" aria-live="polite">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 flex-1">
                    <p className="text-xs font-semibold uppercase tracking-wide text-blue-700">SRMS guidance</p>
                    <h3 className="mt-1 font-semibold text-slate-900">{title}</h3>
                    {next ? (
                        <>
                            <p className="mt-2 text-sm leading-6 text-slate-700">{next.text ?? next.label}</p>
                            {next.hint && <p className="mt-1 text-xs leading-5 text-slate-500">{next.hint}</p>}
                            {stage && <p className="mt-2 text-xs text-slate-500">Suggested focus: {stage}</p>}
                        </>
                    ) : (
                        <>
                            <p className="mt-2 text-sm leading-6 text-slate-700">No urgent blockers or pending actions were reported. You can continue your normal daily work.</p>
                            {stage && <p className="mt-2 text-xs text-slate-500">Current focus: {stage}</p>}
                        </>
                    )}
                </div>
                {next?.href && (
                    <Link href={next.href} className="btn-primary shrink-0 text-sm">
                        Open task <span aria-hidden="true">→</span>
                    </Link>
                )}
            </div>
            {remaining > 0 && (
                <p className="mt-3 border-t border-blue-100 pt-3 text-xs text-slate-600">
                    {remaining} other item{remaining === 1 ? '' : 's'} also need attention. Review the action center below.
                </p>
            )}
        </section>
    )
}
