import { Head, Link, usePage } from '@inertiajs/react'

const cards = [
    { key: 'classes', label: 'Classes' },
    { key: 'students', label: 'Active students' },
    { key: 'teachers', label: 'Assigned teachers' },
]

export default function LevelAdminDashboard({ schoolLevel, stats }) {
    const { auth } = usePage().props

    return (
        <>
            <Head title={`${schoolLevel.name} Workspace`} />
            <div className="min-h-screen bg-slate-50">
                <header className="border-b border-slate-200 bg-white">
                    <div className="mx-auto flex max-w-6xl items-center justify-between px-5 py-4">
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">SRMS · Level workspace</p>
                            <h1 className="mt-1 text-xl font-semibold text-slate-900">{schoolLevel.name}</h1>
                        </div>
                        <div className="flex items-center gap-4">
                            <span className="hidden text-sm text-slate-600 sm:inline">{auth?.user?.name}</span>
                            <Link href="/logout" method="post" as="button" className="text-sm font-medium text-slate-600 hover:text-slate-900">
                                Sign out
                            </Link>
                        </div>
                    </div>
                </header>

                <main className="mx-auto max-w-6xl px-5 py-8">
                    <div className="mb-7">
                        <p className="text-sm text-slate-500">Your account is assigned to this school level. Data shown here is limited to this workspace.</p>
                        <h2 className="mt-2 text-2xl font-semibold text-slate-900">Workspace overview</h2>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-3">
                        {cards.map((card) => (
                            <section key={card.key} className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                                <p className="text-sm text-slate-500">{card.label}</p>
                                <p className="mt-2 text-3xl font-semibold text-slate-900">{stats[card.key] ?? 0}</p>
                            </section>
                        ))}
                    </div>

                    <div className="mt-6">
                        <div className="flex flex-wrap gap-3">
                        <Link href="/level-admin/students" className="btn-primary">Manage students and portal access</Link>
                        <Link href="/level-admin/teachers/assignments" className="btn-secondary">Manage teacher assignments</Link>
                        <Link href="/level-admin/calendar" className="btn-secondary">View academic calendar</Link>
                    </div>
                    </div>

                    <section className="mt-7 rounded-xl border border-slate-200 bg-white p-6">
                        <h3 className="font-semibold text-slate-900">Level boundaries</h3>
                        <p className="mt-2 max-w-3xl text-sm leading-6 text-slate-600">
                            You manage day-to-day operations within {schoolLevel.name}. School-wide records and level transfers remain under Super Admin control.
                        </p>
                        <p className="mt-3 text-xs text-slate-500">
                            The workspace shell is active. Operational modules will be connected to this level scope as they are implemented.
                        </p>
                    </section>
                </main>
            </div>
        </>
    )
}
