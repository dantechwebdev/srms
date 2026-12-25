import { Head, Link, usePage } from '@inertiajs/react'
import OpsQueue from '../../../components/ops/OpsQueue'

export default function LevelAdminOps(props) {
    const { auth } = usePage().props
    return (
        <>
            <Head title="Review Queue" />
            <div className="min-h-screen bg-slate-50">
                <header className="border-b border-slate-200 bg-white">
                    <div className="mx-auto flex max-w-6xl items-center justify-between px-5 py-4">
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">SRMS · Level workspace</p>
                            <h1 className="mt-1 text-xl font-semibold text-slate-900">Review queue</h1>
                        </div>
                        <div className="flex items-center gap-4">
                            <span className="hidden text-sm text-slate-600 sm:inline">{auth?.user?.name}</span>
                            <Link href="/level-admin/dashboard" className="text-sm font-medium text-slate-600 hover:text-slate-900">Dashboard</Link>
                            <Link href="/logout" method="post" as="button" className="text-sm font-medium text-slate-600 hover:text-slate-900">Sign out</Link>
                        </div>
                    </div>
                </header>
                <main className="mx-auto max-w-6xl px-5 py-8">
                    <p className="text-sm text-slate-500 mb-5">
                        Attendance corrections, class issues, submitted marks and report-card preparations
                        for your level only. Approving a correction applies it to the register; returning
                        marks or a preparation unlocks them for the teacher.
                    </p>
                    <OpsQueue {...props} />
                </main>
            </div>
        </>
    )
}
