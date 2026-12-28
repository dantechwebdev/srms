import { Head, router } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { useLearnerTerms } from '../../hooks/useLabels'

function pct(val) {
    if (val === null || val === undefined) return '—'
    const n = Number(val)
    const color = n >= 90 ? 'text-green-700' : n >= 75 ? 'text-amber-600' : 'text-red-600'
    return <span className={`font-semibold ${color}`}>{n}%</span>
}

export default function AttendanceClassReport({ summary, classes, filters }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const [classId, setClassId]   = useState(filters?.class_id ?? '')
    const [streamId, setStreamId] = useState(filters?.stream_id ?? '')
    const [from, setFrom]         = useState(filters?.from ?? '')
    const [to, setTo]             = useState(filters?.to ?? '')

    const selectedClass = classes.find(c => c.id === Number(classId))
    const streamsForClass = selectedClass?.streams ?? []

    const handleLoad = (e) => {
        e.preventDefault()
        router.get('/admin/attendance/reports/class',
            { class_id: classId, stream_id: streamId || undefined, from, to },
            { preserveState: false })
    }

    return (
        <>
            <Head title="Attendance Report" />
            <AdminLayout title="Attendance Report">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Class Attendance Report</h2>
                            <p className="page-subtitle">Summary of {learnerTerm} attendance over a date range.</p>
                        </div>
                        <a href="/admin/attendance" className="btn-secondary text-sm">Back to Register</a>
                    </div>

                    {/* Filters */}
                    <form onSubmit={handleLoad} className="card p-4">
                        <div className="flex flex-wrap gap-3 items-end">
                            <div className="flex-1 min-w-36">
                                <label className="label">Class</label>
                                <select className="input" value={classId}
                                    onChange={e => { setClassId(e.target.value); setStreamId('') }}>
                                    <option value="">Select class…</option>
                                    {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                                </select>
                            </div>
                            {streamsForClass.length > 0 && (
                                <div className="w-36">
                                    <label className="label">Stream</label>
                                    <select className="input" value={streamId} onChange={e => setStreamId(e.target.value)}>
                                        <option value="">All streams</option>
                                        {streamsForClass.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
                                    </select>
                                </div>
                            )}
                            <div className="w-40">
                                <label className="label">From</label>
                                <input type="date" className="input" value={from} onChange={e => setFrom(e.target.value)} />
                            </div>
                            <div className="w-40">
                                <label className="label">To</label>
                                <input type="date" className="input" value={to} onChange={e => setTo(e.target.value)} />
                            </div>
                            <button type="submit" disabled={!classId || !from || !to} className="btn-primary mb-0.5">
                                Generate Report
                            </button>
                        </div>
                    </form>

                    {/* Report table */}
                    {summary && (
                        <div className="card overflow-hidden">
                            <div className="px-5 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                                <p className="text-sm font-medium text-slate-700">
                                    {summary.school_days} school day{summary.school_days !== 1 ? 's' : ''} •
                                    {summary.from} → {summary.to}
                                </p>
                                <span className="text-xs text-slate-500">{summary.rows?.length ?? 0} {learnerTerms}</span>
                            </div>
                            <div className="overflow-x-auto">
                                <table className="table">
                                    <thead>
                                        <tr>
                                            <th>{learnerLabel}</th>
                                            <th className="text-center">Present</th>
                                            <th className="text-center">Absent</th>
                                            <th className="text-center">Late</th>
                                            <th className="text-center">Excused</th>
                                            <th className="text-center">Total</th>
                                            <th className="text-center">Attendance %</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {summary.rows?.map(row => (
                                            <tr key={row.student.id}>
                                                <td>
                                                    <p className="font-medium text-slate-800">{row.student.full_name}</p>
                                                    <p className="text-xs text-slate-400 font-mono">{row.student.admission_number}</p>
                                                </td>
                                                <td className="text-center text-green-700 font-medium">{row.present}</td>
                                                <td className="text-center text-red-600 font-medium">{row.absent}</td>
                                                <td className="text-center text-amber-600 font-medium">{row.late}</td>
                                                <td className="text-center text-blue-600 font-medium">{row.excused}</td>
                                                <td className="text-center text-slate-600">{row.total}</td>
                                                <td className="text-center">{pct(row.percentage)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}
                </div>
            </AdminLayout>
        </>
    )
}
