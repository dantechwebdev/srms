import { Head, Link } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'

export default function StudentDashboard({ student, report_cards, attendance }) {
    const attColor = attendance?.percentage >= 90
        ? 'text-green-700'
        : attendance?.percentage >= 75
            ? 'text-amber-600'
            : 'text-red-600'

    return (
        <>
            <Head title="My Portal" />
            <AdminLayout title="My Portal">
                <div className="max-w-2xl space-y-5">
                    {/* Profile card */}
                    {student ? (
                        <div className="card p-5 flex items-center gap-4">
                            <div className="w-12 h-12 rounded-full bg-blue-100 flex items-center justify-center shrink-0">
                                <span className="text-blue-700 font-bold text-lg">
                                    {student.first_name?.[0]}{student.last_name?.[0]}
                                </span>
                            </div>
                            <div>
                                <h2 className="font-semibold text-slate-900">{student.full_name}</h2>
                                <p className="text-sm text-slate-500 font-mono">{student.admission_number}</p>
                                <p className="text-sm text-slate-500">
                                    {student.class?.name ?? '—'}
                                    {student.stream ? ` · ${student.stream.name}` : ''}
                                </p>
                            </div>
                        </div>
                    ) : (
                        <div className="card p-5 text-sm text-slate-500">
                            Your student profile has not been linked. Contact your administrator.
                        </div>
                    )}

                    {/* Attendance summary */}
                    {attendance && (
                        <div className="card p-5">
                            <h3 className="font-semibold text-slate-800 mb-4">Attendance (Last 90 Days)</h3>
                            <div className="grid grid-cols-4 gap-4 text-center">
                                <div>
                                    <p className={`text-2xl font-bold ${attColor}`}>
                                        {attendance.percentage !== null ? `${attendance.percentage}%` : '—'}
                                    </p>
                                    <p className="text-xs text-slate-500 mt-1">Attendance Rate</p>
                                </div>
                                <div>
                                    <p className="text-2xl font-bold text-green-700">{attendance.present}</p>
                                    <p className="text-xs text-slate-500 mt-1">Days Present</p>
                                </div>
                                <div>
                                    <p className="text-2xl font-bold text-red-600">{attendance.absent}</p>
                                    <p className="text-xs text-slate-500 mt-1">Days Absent</p>
                                </div>
                                <div>
                                    <p className="text-2xl font-bold text-slate-700">{attendance.total}</p>
                                    <p className="text-xs text-slate-500 mt-1">Total Days</p>
                                </div>
                            </div>
                        </div>
                    )}

                    {/* Report cards */}
                    <div className="card p-5">
                        <h3 className="font-semibold text-slate-800 mb-4">My Report Cards</h3>

                        {!report_cards?.length ? (
                            <p className="text-sm text-slate-500">
                                No published report cards yet. Check back after your exams are processed.
                            </p>
                        ) : (
                            <div className="space-y-3">
                                {report_cards.map(card => (
                                    <div key={card.id}
                                        className="flex items-center justify-between px-4 py-3 bg-slate-50 rounded-lg border border-slate-100">
                                        <div>
                                            <p className="text-sm font-medium text-slate-800">
                                                {card.exam_session?.name}
                                            </p>
                                            <p className="text-xs text-slate-400">
                                                {card.exam_session?.term?.replace('_', ' ')} · {card.exam_session?.year}
                                                {card.published_at && ` · Published ${new Date(card.published_at).toLocaleDateString()}`}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-3">
                                            {card.snapshot?.results?.mean_grade && (
                                                <span className="text-lg font-bold text-blue-700">
                                                    {card.snapshot.results.mean_grade}
                                                </span>
                                            )}
                                            <span className="badge-green">Published</span>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}

                        <div className="mt-4 pt-4 border-t border-slate-100">
                            <p className="text-xs text-slate-500 mb-2">
                                To view a report card, use the PIN provided by your school.
                            </p>
                            <Link href="/portal/pin" className="btn-secondary text-sm">
                                Enter PIN to View Report Card →
                            </Link>
                        </div>
                    </div>
                </div>
            </AdminLayout>
        </>
    )
}
