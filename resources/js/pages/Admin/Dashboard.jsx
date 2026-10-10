import { Head, Link } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { formatNaira } from '../../hooks/useCurrency'

function StatCard({ label, value, sub, color = 'blue', href }) {
    const colors = {
        blue:   'bg-blue-50 text-blue-700 border-blue-100',
        green:  'bg-green-50 text-green-700 border-green-100',
        amber:  'bg-amber-50 text-amber-700 border-amber-100',
        red:    'bg-red-50 text-red-700 border-red-100',
        purple: 'bg-purple-50 text-purple-700 border-purple-100',
        slate:  'bg-slate-50 text-slate-700 border-slate-100',
    }
    const inner = (
        <div className={`card p-5 border ${colors[color]} ${href ? 'hover:shadow-md transition-shadow' : ''}`}>
            <p className="text-xs font-semibold uppercase tracking-wide opacity-70 mb-1">{label}</p>
            <p className="text-3xl font-bold leading-none mb-1">{value ?? '—'}</p>
            {sub && <p className="text-xs opacity-60 mt-1">{sub}</p>}
        </div>
    )
    return href ? <Link href={href}>{inner}</Link> : inner
}

function TrendBar({ day }) {
    const total = (day.present ?? 0) + (day.absent ?? 0)
    const pct   = total > 0 ? Math.round((day.present / total) * 100) : 0
    const color = pct >= 90 ? 'bg-green-500' : pct >= 75 ? 'bg-amber-500' : 'bg-red-500'
    return (
        <div className="flex flex-col items-center gap-1 flex-1">
            <div className="w-full bg-slate-100 rounded-full overflow-hidden" style={{ height: 40 }}>
                <div className={`${color} w-full rounded-full`} style={{ height: `${pct}%`, marginTop: `${100 - pct}%` }} />
            </div>
            <span className="text-xs text-slate-400 font-mono">
                {new Date(day.date).toLocaleDateString('en-NG', { weekday: 'short' })}
            </span>
            <span className="text-xs font-semibold text-slate-600">{pct}%</span>
        </div>
    )
}

// Full literal class names, not concatenated at runtime: Tailwind only
// generates CSS for class strings it can find literally in source, and
// `badge-amber` does not exist in app.css (only green/red/blue/gray do) —
// a `badge-${color}` template would have silently rendered unstyled.
const HEALTH_BADGE_CLASS = { healthy: 'badge-green', warning: 'badge-gray', critical: 'badge-red' }

export default function Dashboard({ stats, recent_sessions, attendance_trend, term_label, fees, system_health }) {
    const attColor = stats?.attendance_pct >= 90 ? 'green' : stats?.attendance_pct >= 75 ? 'amber' : 'red'

    return (
        <>
            <Head title="Dashboard" />
            <AdminLayout title="Dashboard">
                <div className="space-y-6">
                    <div className="flex items-center justify-between gap-2">
                        <div className="flex items-center gap-2">
                            <span className="badge-blue capitalize">{term_label}</span>
                            <span className="text-xs text-slate-500">Current academic period</span>
                        </div>
                        {system_health && (
                            <span className={`${HEALTH_BADGE_CLASS[system_health.status] ?? 'badge-gray'} text-xs capitalize`}>
                                System: {system_health.status}
                            </span>
                        )}
                    </div>

                    <div className="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4">
                        <StatCard label="Students"     value={stats?.students}      color="blue"   href="/admin/students" sub="active enrolment" />
                        <StatCard label="Teachers"     value={stats?.teachers}      color="purple" href="/admin/teachers" sub="on staff" />
                        <StatCard label="Classes"      value={stats?.classes}       color="slate"  href="/admin/classes"  sub="active" />
                        <StatCard label="Present Today" value={stats?.present_today} color="green"  sub="across all classes" />
                        <StatCard label="Absent Today"  value={stats?.absent_today}  color="red"    sub="across all classes" />
                        <StatCard label="Attendance %"  value={stats?.attendance_pct !== null ? `${stats?.attendance_pct}%` : '—'} color={attColor}
                            sub={`${stats?.classes_marked}/${stats?.classes_total} classes marked`} />
                    </div>

                    {fees && (
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <StatCard label="Billed This Term"     value={formatNaira(fees.total_billed)}      color="blue" href="/admin/fees/summary" />
                            <StatCard label="Outstanding"          value={formatNaira(fees.total_outstanding)} color="red"  href="/admin/fees/invoices" />
                            <StatCard label="Overdue Invoices"     value={fees.overdue_count}                  color="amber" href="/admin/fees/invoices?status=overdue" />
                        </div>
                    )}

                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
                        {attendance_trend?.length > 0 && (
                            <div className="card p-5">
                                <h3 className="font-semibold text-slate-800 mb-4">Attendance Trend — Last 14 Days</h3>
                                <div className="flex items-end gap-1.5 h-24">
                                    {attendance_trend.map((day, i) => <TrendBar key={i} day={day} />)}
                                </div>
                                <div className="flex gap-4 mt-3 text-xs text-slate-500">
                                    <span className="flex items-center gap-1"><span className="w-2.5 h-2.5 rounded-sm bg-green-500 inline-block" />≥90%</span>
                                    <span className="flex items-center gap-1"><span className="w-2.5 h-2.5 rounded-sm bg-amber-500 inline-block" />75–90%</span>
                                    <span className="flex items-center gap-1"><span className="w-2.5 h-2.5 rounded-sm bg-red-500 inline-block" />&lt;75%</span>
                                </div>
                            </div>
                        )}

                        <div className="card p-5">
                            <div className="flex items-center justify-between mb-4">
                                <h3 className="font-semibold text-slate-800">Recent Exam Sessions</h3>
                                <Link href="/admin/results" className="text-xs text-blue-700 hover:underline">View all →</Link>
                            </div>
                            {!recent_sessions?.length ? (
                                <p className="text-sm text-slate-500">No exam sessions yet.</p>
                            ) : recent_sessions.map(s => (
                                <div key={s.id} className="flex items-center justify-between py-2 px-3 bg-slate-50 rounded-lg mb-2">
                                    <div>
                                        <p className="text-sm font-medium text-slate-800 truncate max-w-48">{s.name}</p>
                                        <p className="text-xs text-slate-400">{s.class?.name} · {s.term?.replace('_', ' ')} {s.year}</p>
                                    </div>
                                    <span className={s.is_published ? 'badge-green' : 'badge-gray'}>
                                        {s.is_published ? 'Published' : 'Draft'}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className="card p-5">
                        <h3 className="font-semibold text-slate-800 mb-4">Quick Actions</h3>
                        <div className="flex flex-wrap gap-3">
                            {[
                                ['/admin/attendance',              '📋 Take Attendance'],
                                ['/admin/students/create',         '👤 Enrol Student'],
                                ['/admin/results/sessions/create', '📝 New Exam Session'],
                                ['/admin/report-cards',            '📄 Report Cards'],
                                ['/admin/pins',                    '🔑 Manage PINs'],
                                ['/admin/promotions',              '🎓 Promotions'],
                            ].map(([href, label]) => (
                                <Link key={href} href={href} className="btn-secondary text-sm">{label}</Link>
                            ))}
                        </div>
                    </div>
                </div>
            </AdminLayout>
        </>
    )
}
