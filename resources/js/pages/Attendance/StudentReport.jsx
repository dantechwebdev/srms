import { Head, router } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { useLearnerTerms } from '../../hooks/useLabels'

const STATUS_COLORS = {
    present: 'badge-green',
    absent:  'badge-red',
    late:    'badge-orange',
    excused: 'badge-blue',
}

function StatCard({ label, value, color }) {
    return (
        <div className="card p-4 text-center">
            <p className={`text-3xl font-bold ${color}`}>{value}</p>
            <p className="text-xs text-slate-500 mt-1">{label}</p>
        </div>
    )
}

export default function AttendanceStudentReport({ summary, studentId, filters }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const [from, setFrom] = useState(filters?.from ?? '')
    const [to, setTo]     = useState(filters?.to ?? '')

    const handleLoad = (e) => {
        e.preventDefault()
        router.get(`/admin/attendance/reports/student/${studentId}`,
            { from, to }, { preserveState: false })
    }

    const pctColor = summary?.percentage >= 90
        ? 'text-green-700'
        : summary?.percentage >= 75
            ? 'text-amber-600'
            : 'text-red-600'

    return (
        <>
            <Head title={`${learnerLabel} Attendance`} />
            <AdminLayout title={`${learnerLabel} Attendance Report`}>
                <div className="max-w-3xl space-y-5">
                    <div className="page-header">
                        <h2 className="page-title">{learnerLabel} Attendance History</h2>
                        <a href="/admin/attendance" className="btn-secondary text-sm">Back to Register</a>
                    </div>

                    {/* Date range filter */}
                    <form onSubmit={handleLoad} className="card p-4">
                        <div className="flex flex-wrap gap-3 items-end">
                            <div className="w-40">
                                <label className="label">From</label>
                                <input type="date" className="input" value={from}
                                    onChange={e => setFrom(e.target.value)} />
                            </div>
                            <div className="w-40">
                                <label className="label">To</label>
                                <input type="date" className="input" value={to}
                                    onChange={e => setTo(e.target.value)} />
                            </div>
                            <button type="submit" disabled={!from || !to} className="btn-primary mb-0.5">
                                Load
                            </button>
                        </div>
                    </form>

                    {summary && (
                        <>
                            {/* Summary stats */}
                            <div className="grid grid-cols-2 sm:grid-cols-5 gap-3">
                                <StatCard label="Attendance %" value={`${summary.percentage}%`} color={pctColor} />
                                <StatCard label="Present"       value={summary.present}    color="text-green-700" />
                                <StatCard label="Absent"        value={summary.absent}     color="text-red-600" />
                                <StatCard label="Late"          value={summary.late}       color="text-amber-600" />
                                <StatCard label="Excused"       value={summary.excused}    color="text-blue-600" />
                            </div>

                            {/* Record history */}
                            <div className="card overflow-hidden">
                                <div className="px-5 py-3 bg-slate-50 border-b border-slate-200">
                                    <p className="text-sm font-medium text-slate-700">
                                        {summary.total} record{summary.total !== 1 ? 's' : ''} •
                                        {filters.from} → {filters.to}
                                    </p>
                                </div>
                                {summary.records?.length === 0 ? (
                                    <div className="px-5 py-8 text-center text-sm text-slate-500">
                                        No attendance records found for this period.
                                    </div>
                                ) : (
                                    <table className="table">
                                        <thead>
                                            <tr>
                                                <th>Date</th>
                                                <th>Class</th>
                                                <th>Status</th>
                                                <th>Remarks</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {summary.records?.map(record => (
                                                <tr key={record.id}>
                                                    <td className="font-mono text-xs text-slate-700">
                                                        {new Date(record.date).toLocaleDateString('en-KE', {
                                                            weekday: 'short', day: '2-digit',
                                                            month: 'short', year: 'numeric',
                                                        })}
                                                    </td>
                                                    <td className="text-slate-600">
                                                        {record.class?.name ?? '—'}
                                                    </td>
                                                    <td>
                                                        <span className={STATUS_COLORS[record.status] ?? 'badge-gray'}>
                                                            {record.status.charAt(0).toUpperCase() + record.status.slice(1)}
                                                        </span>
                                                    </td>
                                                    <td className="text-slate-500 text-xs">
                                                        {record.remarks ?? '—'}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                )}
                            </div>
                        </>
                    )}
                </div>
            </AdminLayout>
        </>
    )
}
