import { Head, Link } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { EmptyState } from '../../components/ui'

export default function ParentDashboard({ children, announcements, hasProfile }) {
    return (
        <>
            <Head title="My Children" />
            <AdminLayout title="My Children">
                <div className="space-y-6">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">My Children</h2>
                            <p className="page-subtitle">Attendance, results, and fees for your children.</p>
                        </div>
                    </div>

                    {!hasProfile ? (
                        <div className="card p-6 text-sm text-slate-600">
                            Your account is not yet linked to a guardian profile. Contact the school office to have this set up.
                        </div>
                    ) : children.length === 0 ? (
                        <EmptyState title="No children linked yet" description="Contact the school office to have your children linked to your account." />
                    ) : (
                        <div className="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
                            {children.map(child => (
                                <Link key={child.id} href={`/parent/students/${child.id}`} className="card p-5 block hover:border-blue-300 transition-colors">
                                    <p className="font-semibold text-slate-800">{child.full_name}</p>
                                    <p className="text-xs text-slate-400 font-mono mt-0.5">{child.admission_number}</p>
                                    <p className="text-sm text-slate-500 mt-2">{child.class}{child.stream ? ` — ${child.stream}` : ''}</p>
                                </Link>
                            ))}
                        </div>
                    )}

                    <div className="card overflow-hidden">
                        <div className="px-5 py-3 bg-slate-50 border-b border-slate-200 font-semibold text-sm text-slate-800">Announcements</div>
                        {announcements.length === 0 ? (
                            <p className="px-5 py-6 text-sm text-slate-500">No announcements at this time.</p>
                        ) : (
                            <div className="divide-y divide-slate-100">
                                {announcements.map(a => (
                                    <div key={a.id} className="px-5 py-3">
                                        <p className="font-medium text-slate-800 text-sm">{a.title}</p>
                                        <p className="text-sm text-slate-500 mt-0.5">{a.body}</p>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            </AdminLayout>
        </>
    )
}
