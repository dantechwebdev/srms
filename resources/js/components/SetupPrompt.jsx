import { Link, router, usePage } from '@inertiajs/react'
import { useEffect, useState } from 'react'

/**
 * First-login setup choice for admin / level_admin.
 *
 * Keep this nudge on the role dashboard only. Once an administrator
 * follows a setup step into a real workflow (students, classes, calendar,
 * assignments, etc.), the nudge must get out of the way and never cover
 * the task they deliberately opened.
 */
export default function SetupPrompt() {
    const { setupPrompt } = usePage().props
    const currentPath = usePage().url
    const [hidden, setHidden] = useState(false)
    const [dismissing, setDismissing] = useState(false)

    const dashboardPath = setupPrompt?.role === 'level_admin'
        ? '/level-admin/dashboard'
        : '/admin/dashboard'
    const isDashboard = currentPath.split('?')[0].replace(/\/$/, '') === dashboardPath

    useEffect(() => {
        if (!isDashboard || hidden) return undefined

        const onKeyDown = (event) => {
            if (event.key === 'Escape') setHidden(true)
        }

        window.addEventListener('keydown', onKeyDown)
        return () => window.removeEventListener('keydown', onKeyDown)
    }, [isDashboard, hidden])

    if (!setupPrompt?.show || hidden || !isDashboard) return null

    const goToDashboard = () => {
        setDismissing(true)
        router.post(setupPrompt.dismiss_href, {}, {
            onSuccess: () => setHidden(true),
            onError: () => setDismissing(false),
            onFinish: () => setDismissing(false),
        })
    }

    return (
        <div
            className="fixed inset-0 z-40 flex items-center justify-center bg-slate-950/45 p-4 backdrop-blur-[2px]"
            role="presentation"
            onMouseDown={(event) => {
                if (event.target === event.currentTarget) setHidden(true)
            }}
        >
            <section
                className="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl shadow-slate-950/20"
                role="dialog"
                aria-modal="true"
                aria-labelledby="setup-prompt-title"
                onMouseDown={(event) => event.stopPropagation()}
            >
                <div className="flex items-start justify-between gap-4">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-[.14em] text-teal-700">Setup guide</p>
                        <h2 id="setup-prompt-title" className="mt-2 text-lg font-semibold text-slate-900">
                            Finish setting up {setupPrompt.role === 'level_admin' ? 'your level' : 'your school'}?
                        </h2>
                    </div>
                    <button
                        type="button"
                        onClick={() => setHidden(true)}
                        className="rounded-lg p-2 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Close setup reminder"
                    >
                        <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                            <path d="m6 6 12 12M18 6 6 18" strokeWidth="1.8" strokeLinecap="round" />
                        </svg>
                    </button>
                </div>
                <p className="mt-3 text-sm leading-6 text-slate-600">
                    Setup is {setupPrompt.percent}% complete
                    {setupPrompt.next_step && <>. Next up is <strong className="text-slate-800">{setupPrompt.next_step.label}</strong>.</>}
                    {' '}The guided wizard walks through what is left. You can skip optional steps and resume any time.
                </p>
                <div className="mt-4 h-2 overflow-hidden rounded-full bg-slate-100" role="progressbar"
                    aria-valuenow={setupPrompt.percent} aria-valuemin="0" aria-valuemax="100">
                    <div className="h-full rounded-full bg-teal-700 transition-all" style={{ width: `${setupPrompt.percent}%` }} />
                </div>
                <div className="mt-5 flex flex-wrap gap-3">
                    <Link href={setupPrompt.wizard_href} className="btn-primary text-sm">
                        Continue setup
                    </Link>
                    <button type="button" onClick={goToDashboard} disabled={dismissing}
                        className="btn-secondary text-sm disabled:opacity-60">
                        {dismissing ? 'Opening…' : 'Go to dashboard'}
                    </button>
                </div>
                <p className="mt-3 text-xs text-slate-400">
                    You can close this reminder and continue working. Setup remains available from the navigation.
                </p>
            </section>
        </div>
    )
}
