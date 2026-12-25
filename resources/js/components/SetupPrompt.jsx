import { Link, router, usePage } from '@inertiajs/react'
import { useState } from 'react'

/**
 * First-login setup choice for admin / level_admin.
 *
 * Data comes from the `setupPrompt` Inertia shared prop
 * (HandleInertiaRequests + SetupPromptService): it is non-null only
 * while the user has never dismissed the prompt and their wizard is
 * incomplete. Rendered once in AdminLayout, so it appears on the
 * dashboard/login landing without any dashboard page owning it.
 *
 * "Go to Dashboard" POSTs dismiss_href (persists
 * users.setup_prompt_dismissed_at, idempotent) and lands on the
 * dashboard — the wizard stays in the nav and the dashboard is never
 * blocked. Choosing the wizard does not dismiss: if setup is still
 * incomplete and undismissed, the choice is offered again next
 * landing, but never on the wizard page itself.
 */
export default function SetupPrompt() {
    const { setupPrompt } = usePage().props
    const currentPath = usePage().url
    const [hidden, setHidden] = useState(false)
    const [dismissing, setDismissing] = useState(false)

    if (!setupPrompt?.show || hidden) return null
    if (currentPath.startsWith(setupPrompt.wizard_href)) return null

    const goToDashboard = () => {
        setDismissing(true)
        router.post(setupPrompt.dismiss_href, {}, {
            onSuccess: () => setHidden(true),
            onError: () => setDismissing(false),
            onFinish: () => setDismissing(false),
        })
    }

    return (
        <div className="fixed inset-0 z-40 flex items-center justify-center bg-black/40 p-4"
            role="dialog" aria-modal="true" aria-labelledby="setup-prompt-title">
            <div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
                <h2 id="setup-prompt-title" className="text-lg font-semibold text-slate-900">
                    Finish setting up {setupPrompt.role === 'level_admin' ? 'your level' : 'your school'}?
                </h2>
                <p className="mt-2 text-sm leading-6 text-slate-600">
                    Setup is {setupPrompt.percent}% complete
                    {setupPrompt.next_step && <> — next up is <strong className="text-slate-800">{setupPrompt.next_step.label}</strong></>}.
                    The guided wizard walks through what is left, in order, and you can
                    skip optional steps and resume any time.
                </p>
                <div className="mt-3 h-2 overflow-hidden rounded-full bg-slate-100" role="progressbar"
                    aria-valuenow={setupPrompt.percent} aria-valuemin="0" aria-valuemax="100">
                    <div className="h-full rounded-full bg-blue-700" style={{ width: `${setupPrompt.percent}%` }} />
                </div>
                <div className="mt-5 flex flex-wrap gap-3">
                    <Link href={setupPrompt.wizard_href} className="btn-primary text-sm">
                        Open Setup Wizard
                    </Link>
                    <button type="button" onClick={goToDashboard} disabled={dismissing}
                        className="btn-secondary text-sm disabled:opacity-60">
                        {dismissing ? 'Opening…' : 'Go to Dashboard'}
                    </button>
                </div>
                <p className="mt-3 text-xs text-slate-400">
                    Going to the dashboard dismisses this prompt; the wizard stays available in the menu.
                </p>
            </div>
        </div>
    )
}
