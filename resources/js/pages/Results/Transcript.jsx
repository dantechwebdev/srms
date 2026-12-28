import { Head, Link } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { useLearnerTerms } from '../../hooks/useLabels'

export default function Transcript({ transcript }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const { student, sessions } = transcript

    return (
        <>
            <Head title={`Transcript — ${student.full_name}`} />
            <AdminLayout title={`${learnerLabel} Transcript`}>
                <div className="max-w-3xl space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Academic Transcript</h2>
                        </div>
                        <Link href={`/admin/students/${student.id}`} className="btn-secondary">
                            ← {learnerLabel} Profile
                        </Link>
                    </div>

                    <div className="card p-5 flex items-center gap-4">
                        <div className="w-12 h-12 rounded-full bg-blue-100 flex items-center justify-center shrink-0">
                            <span className="text-blue-700 font-semibold">
                                {student.first_name?.[0]}{student.last_name?.[0]}
                            </span>
                        </div>
                        <div>
                            <p className="font-semibold text-slate-900">{student.full_name}</p>
                            <p className="text-sm text-slate-500 font-mono">{student.admission_number}</p>
                            <p className="text-sm text-slate-500">
                                {student.class?.name ?? '—'} {student.stream ? `· ${student.stream.name}` : ''}
                            </p>
                        </div>
                    </div>

                    {sessions.length === 0 ? (
                        <div className="card px-6 py-10 text-center text-slate-500 text-sm">
                            No published results found for this student.
                        </div>
                    ) : sessions.map(s => (
                        <div key={s.id} className="card overflow-hidden">
                            <div className="px-5 py-3 bg-slate-50 border-b border-slate-200 flex justify-between items-center">
                                <span className="font-semibold text-slate-800">{s.name}</span>
                                <span className="text-xs text-slate-500">
                                    {s.term?.replace('_', ' ')} · {s.year}
                                </span>
                            </div>
                            <table className="table">
                                <thead>
                                    <tr>
                                        <th>Subject</th>
                                        <th className="text-center">Score</th>
                                        <th className="text-center">Grade</th>
                                        <th>Remarks</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {s.results?.map(r => (
                                        <tr key={r.id}>
                                            <td className="font-medium text-slate-800">
                                                {r.subject?.name ?? '—'}
                                            </td>
                                            <td className="text-center">
                                                {r.is_absent
                                                    ? <span className="text-slate-400 italic">Absent</span>
                                                    : <span className="font-mono">{r.score}</span>
                                                }
                                            </td>
                                            <td className="text-center font-bold text-blue-700">
                                                {r.grade ?? '—'}
                                            </td>
                                            <td className="text-slate-500 text-sm">
                                                {r.remarks ?? '—'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ))}
                </div>
            </AdminLayout>
        </>
    )
}
