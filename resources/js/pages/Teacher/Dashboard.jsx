import { Head, Link } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'

export default function TeacherDashboard({ teacher, classes, pending_attendance, recent_sessions, current_session, current_assignments = [] }) {
    return (
        <>
            <Head title="Teacher Dashboard" />
            <AdminLayout title="My Dashboard">
                <div className="space-y-5">
                    {/* Welcome */}
                    <div className="card p-5 flex items-center gap-4">
                        <div className="w-12 h-12 rounded-full bg-green-100 flex items-center justify-center shrink-0">
                            <span className="text-green-700 font-bold text-lg">
                                {teacher?.first_name?.[0]}{teacher?.last_name?.[0]}
                            </span>
                        </div>
                        <div>
                            <h2 className="font-semibold text-slate-900">{teacher?.full_name ?? 'Teacher'}</h2>
                            <p className="text-sm text-slate-500">
                                {teacher?.specialization ?? ''} · {teacher?.employee_number}
                            </p>
                        </div>
                    </div>

                    <section className="card p-5">
                        <div className="mb-4 flex items-center justify-between gap-3">
                            <div>
                                <h3 className="font-semibold text-slate-800">My Current Teaching Assignments</h3>
                                <p className="mt-1 text-xs text-slate-500">{current_session?.name ?? 'No current academic session'}</p>
                            </div>
                        </div>
                        {current_assignments.length ? (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead><tr className="border-b text-left text-slate-500"><th className="py-2 pr-4">Class</th><th className="py-2 pr-4">Role / Subject</th><th className="py-2 pr-4">Stream</th><th className="py-2">Period</th></tr></thead>
                                    <tbody>
                                        {current_assignments.map(item => <tr key={item.id} className="border-b last:border-0">
                                            <td className="py-3 pr-4">{item.school_class?.name}{item.school_class?.section && item.school_class.section !== 'general' ? ' · ' + item.school_class.section : ''}</td>
                                            <td className="py-3 pr-4">{item.assignment_type === 'class_teacher' ? 'Class Teacher' : item.subject?.name}</td>
                                            <td className="py-3 pr-4">{item.stream?.name ?? 'Whole class'}</td>
                                            <td className="py-3">{item.term?.name ?? 'Full session'}</td>
                                        </tr>)}
                                    </tbody>
                                </table>
                            </div>
                        ) : <p className="text-sm text-slate-500">No session-specific allocations have been recorded yet. Older class allocations may still appear under My Classes; ask your Level Admin to record your current-session assignments.</p>}
                    </section>

                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
                        {/* Pending attendance */}
                        <div className="card p-5">
                            <div className="flex items-center justify-between mb-4">
                                <h3 className="font-semibold text-slate-800">Attendance Pending Today</h3>
                                <Link href="/teacher/attendance" className="text-xs text-blue-700 hover:underline">
                                    Go to register →
                                </Link>
                            </div>
                            {pending_attendance?.length === 0 ? (
                                <div className="flex items-center gap-2 text-sm text-green-700">
                                    <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" />
                                    </svg>
                                    All classes marked for today.
                                </div>
                            ) : (
                                <div className="space-y-2">
                                    {pending_attendance.map(cls => (
                                        <Link
                                            key={cls.id}
                                            href={`/teacher/attendance?class_id=${cls.id}&date=${new Date().toISOString().split('T')[0]}`}
                                            className="flex items-center justify-between px-3 py-2 bg-amber-50 border border-amber-200 rounded-lg hover:bg-amber-100 transition-colors"
                                        >
                                            <span className="text-sm font-medium text-amber-800">{cls.name}</span>
                                            <span className="text-xs text-amber-600">Mark attendance →</span>
                                        </Link>
                                    ))}
                                </div>
                            )}
                        </div>

                        {/* My classes */}
                        <div className="card p-5">
                            <h3 className="font-semibold text-slate-800 mb-4">My Classes</h3>
                            {classes?.length === 0 ? (
                                <p className="text-sm text-slate-500">No classes assigned yet.</p>
                            ) : (
                                <div className="space-y-2">
                                    {classes.map(cls => (
                                        <div key={cls.id} className="flex items-center justify-between px-3 py-2 bg-slate-50 rounded-lg">
                                            <div>
                                                <p className="text-sm font-medium text-slate-800">{cls.name}</p>
                                                {cls.streams?.length > 0 && (
                                                    <p className="text-xs text-slate-400">
                                                        {cls.streams.map(s => s.name).join(', ')}
                                                    </p>
                                                )}
                                            </div>
                                            {cls.pivot?.is_class_teacher && (
                                                <span className="badge-blue text-xs">Class Teacher</span>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </div>

                    {/* Recent sessions */}
                    {recent_sessions?.length > 0 && (
                        <div className="card p-5">
                            <div className="flex items-center justify-between mb-4">
                                <h3 className="font-semibold text-slate-800">Recent Exam Sessions</h3>
                                <Link href="/teacher/results" className="text-xs text-blue-700 hover:underline">
                                    All sessions →
                                </Link>
                            </div>
                            <div className="space-y-2">
                                {recent_sessions.map(s => (
                                    <Link
                                        key={s.id}
                                        href="/teacher/results"
                                        className="flex items-center justify-between px-3 py-2 bg-slate-50 rounded-lg hover:bg-slate-100 transition-colors"
                                    >
                                        <div>
                                            <p className="text-sm font-medium text-slate-800">{s.name}</p>
                                            <p className="text-xs text-slate-400">{s.class?.name} · {s.term?.replace('_', ' ')} {s.year}</p>
                                        </div>
                                        <span className={s.is_published ? 'badge-green' : 'badge-gray'}>
                                            {s.is_published ? 'Published' : 'Draft'}
                                        </span>
                                    </Link>
                                ))}
                            </div>
                        </div>
                    )}
                </div>
            </AdminLayout>
        </>
    )
}
