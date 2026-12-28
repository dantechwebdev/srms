import { Head, Link } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { useLearnerTerms } from '../../hooks/useLabels'

export default function SessionReport({ report }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const { session, subjects, rows } = report

    return (
        <>
            <Head title={`Report — ${session.name}`} />
            <AdminLayout title="Session Report">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">{session.name}</h2>
                            <p className="page-subtitle">
                                {session.class?.name} · {rows?.length ?? 0} {learnerTerms}
                            </p>
                        </div>
                        <Link href={`/admin/results/sessions/${session.id}`} className="btn-secondary">
                            ← Back to Session
                        </Link>
                    </div>

                    <div className="card overflow-x-auto">
                        <table className="table text-xs whitespace-nowrap">
                            <thead>
                                <tr>
                                    <th className="sticky left-0 bg-slate-50">Pos</th>
                                    <th className="sticky left-8 bg-slate-50 min-w-40">{learnerLabel}</th>
                                    {subjects.map(s => (
                                        <th key={s.id} className="text-center min-w-20">{s.code}</th>
                                    ))}
                                    <th className="text-center">Total Pts</th>
                                    <th className="text-center">Mean Grade</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows?.map(row => (
                                    <tr key={row.student.id}>
                                        <td className="sticky left-0 bg-white font-bold text-slate-700 w-8">
                                            {row.position}
                                        </td>
                                        <td className="sticky left-8 bg-white">
                                            <p className="font-medium text-slate-800">{row.student.full_name}</p>
                                            <p className="text-slate-400 font-mono">{row.student.admission_number}</p>
                                        </td>
                                        {subjects.map(s => {
                                            const r = row.results?.[s.id]
                                            if (!r) return <td key={s.id} className="text-center text-slate-200">—</td>
                                            if (r.is_absent) return (
                                                <td key={s.id} className="text-center text-slate-400 italic">ABS</td>
                                            )
                                            const passed = Number(r.score) >= s.pass_mark
                                            return (
                                                <td key={s.id} className="text-center">
                                                    <span className={passed ? 'text-green-700' : 'text-red-600'}>
                                                        {r.score}
                                                    </span>
                                                    <span className="text-slate-400 ml-1">({r.grade})</span>
                                                </td>
                                            )
                                        })}
                                        <td className="text-center font-semibold text-slate-800">
                                            {row.total_points}
                                        </td>
                                        <td className="text-center font-bold text-blue-700 text-sm">
                                            {row.mean_grade}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </AdminLayout>
        </>
    )
}
