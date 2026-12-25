/**
 * The three states the wizard keeps distinct:
 *  1. Setup progress        — checklist completion (this wizard)
 *  2. Operational readiness — term lifecycle phase (can the term run?)
 *  3. Session state         — which session/term is current
 * A school can be 100% set up but still "in session", or mid-setup
 * with a term already running; collapsing these into one number hides
 * exactly what an admin needs to act on.
 */
export default function SetupStateSummary({ setup }) {
    const progress = setup.setup_progress ?? {}
    const readiness = setup.operational_readiness ?? {}
    const sessionState = setup.session_state ?? {}

    return (
        <div className="grid gap-4 sm:grid-cols-3">
            <section className="card p-5">
                <p className="text-xs font-semibold uppercase tracking-wider text-slate-400">Setup progress</p>
                <p className="mt-2 text-2xl font-bold text-blue-700">{setup.percent}%</p>
                <div className="mt-2 h-2 overflow-hidden rounded-full bg-slate-100" role="progressbar"
                    aria-valuenow={setup.percent} aria-valuemin="0" aria-valuemax="100">
                    <div className="h-full rounded-full bg-blue-700 transition-all" style={{ width: `${setup.percent}%` }} />
                </div>
                <p className="mt-2 text-xs text-slate-500">
                    {progress.required_done}/{progress.required_total} required steps
                    {progress.optional_total > 0 && (
                        <> · {progress.optional_done}/{progress.optional_total} optional
                            {progress.optional_skipped > 0 && <> ({progress.optional_skipped} skipped)</>}</>
                    )}
                </p>
            </section>

            <section className="card p-5">
                <p className="text-xs font-semibold uppercase tracking-wider text-slate-400">Operational readiness</p>
                <p className="mt-2 text-2xl font-bold text-slate-800">{readiness.phase_label ?? '—'}</p>
                <p className="mt-2 text-xs text-slate-500">
                    {readiness.next_action
                        ? <>Next: {readiness.next_action.label}. {readiness.next_action.hint}</>
                        : 'Term lifecycle phase, derived from real attendance/results data.'}
                </p>
            </section>

            <section className="card p-5">
                <p className="text-xs font-semibold uppercase tracking-wider text-slate-400">Session state</p>
                <p className="mt-2 text-2xl font-bold text-slate-800">
                    {sessionState.session?.name ?? 'No session'}
                </p>
                <p className="mt-2 text-xs text-slate-500">
                    {sessionState.term
                        ? <>{sessionState.term.name}
                            {sessionState.term.start_date && sessionState.term.end_date
                                ? <> · {sessionState.term.start_date} → {sessionState.term.end_date}</>
                                : ' · term dates not set'}</>
                        : 'No current term configured yet.'}
                </p>
            </section>
        </div>
    )
}
