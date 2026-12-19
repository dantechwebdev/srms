import { Head, Link } from '@inertiajs/react'

function DateValue({ value }) {
    return <span>{value ?? 'Not configured'}</span>
}

export default function LevelCalendarIndex({ schoolLevel, session, calendars = [] }) {
    return (
        <>
            <Head title="Academic Calendar" />
            <div className="min-h-screen bg-slate-50">
                <header className="border-b border-slate-200 bg-white">
                    <div className="mx-auto flex max-w-6xl items-center justify-between px-5 py-4">
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">Level Admin workspace</p>
                            <h1 className="mt-1 text-xl font-semibold text-slate-900">{schoolLevel?.name} · Academic Calendar</h1>
                        </div>
                        <Link href="/level-admin/dashboard" className="btn-secondary">Back to dashboard</Link>
                    </div>
                </header>

                <main className="mx-auto max-w-6xl space-y-5 px-5 py-8">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Your level calendar</h2>
                            <p className="page-subtitle">Shared term dates are inherited unless the Super Admin has set an override for {schoolLevel?.name}.</p>
                        </div>
                        <span className="badge-blue">{session?.name ?? 'No current session'}</span>
                    </div>

                    {calendars.length ? calendars.map(term => (
                        <section key={term.term_id} className="card space-y-4 p-6">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h3 className="font-semibold text-slate-900">{term.term_name}</h3>
                                <span className={term.start_date_overridden || term.end_date_overridden ? 'badge-blue' : 'badge-gray'}>
                                    {term.start_date_overridden || term.end_date_overridden ? 'Level date override' : 'Shared dates inherited'}
                                </span>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="rounded-lg bg-slate-50 p-4">
                                    <p className="text-xs font-medium uppercase tracking-wide text-slate-500">Term begins</p>
                                    <p className="mt-1 text-lg font-semibold text-slate-900"><DateValue value={term.start_date} /></p>
                                    {term.start_date_overridden && <p className="mt-1 text-xs text-slate-500">Shared date: {term.shared_start_date ?? 'Not set'}</p>}
                                </div>
                                <div className="rounded-lg bg-slate-50 p-4">
                                    <p className="text-xs font-medium uppercase tracking-wide text-slate-500">Term ends</p>
                                    <p className="mt-1 text-lg font-semibold text-slate-900"><DateValue value={term.end_date} /></p>
                                    {term.end_date_overridden && <p className="mt-1 text-xs text-slate-500">Shared date: {term.shared_end_date ?? 'Not set'}</p>}
                                </div>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <h4 className="text-sm font-semibold text-slate-800">Midterm</h4>
                                    <p className="mt-1 text-sm text-slate-600"><DateValue value={term.midterm_start_date} /> → <DateValue value={term.midterm_end_date} /></p>
                                </div>
                                <div>
                                    <h4 className="text-sm font-semibold text-slate-800">Holidays / non-school days</h4>
                                    {term.holiday_dates?.length ? (
                                        <ul className="mt-1 space-y-1 text-sm text-slate-600">{term.holiday_dates.map(date => <li key={date}>{date}</li>)}</ul>
                                    ) : <p className="mt-1 text-sm text-slate-500">No level-specific holidays configured.</p>}
                                </div>
                            </div>
                            {term.notes && <div className="rounded-lg border border-slate-200 p-3 text-sm text-slate-600"><strong>Notes:</strong> {term.notes}</div>}
                        </section>
                    )) : <section className="card p-6 text-sm text-slate-500">No terms are configured for the current academic session. Contact the Super Admin.</section>}
                </main>
            </div>
        </>
    )
}
