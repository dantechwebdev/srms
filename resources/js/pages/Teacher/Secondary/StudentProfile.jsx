import { Head, Link } from '@inertiajs/react'
import AdminLayout from '../../../components/layout/AdminLayout'

export default function SecondaryStudentProfile({ profile }) {
    const s = profile.student
    const att = profile.attendance_summary
    const period = profile.period_attendance_summary
    return (
        <>
            <Head title={s.full_name} />
            <AdminLayout title="Student Profile">
                <div className="space-y-5">
                    <Link className="btn-secondary btn-sm min-h-11" href="/teacher/secondary">← Secondary Workspace</Link>
                    <section className="panel px-4 py-5 sm:px-5">
                        <div className="flex flex-wrap items-center gap-4">
                            {s.photo_url
                                ? <img src={s.photo_url} alt="" className="h-16 w-16 rounded-full object-cover" />
                                : <span className="flex h-16 w-16 items-center justify-center rounded-full text-lg font-bold text-white" style={{ background: 'var(--ink-800)' }}>
                                    {s.full_name.split(' ').map(w => w[0]).slice(0, 2).join('')}</span>}
                            <div>
                                <h2 className="text-[22px] font-semibold text-slate-900">{s.full_name}</h2>
                                <p className="text-sm text-slate-500">
                                    {[s.admission_number, s.class_name, s.stream_name, s.inclination, s.arm ? `arm ${s.arm}` : null, s.status].filter(Boolean).join(' · ')}
                                </p>
                                <p className="text-sm text-slate-500">
                                    Viewing as {profile.viewer_role === 'class_teacher' ? 'class teacher' : 'subject teacher'}
                                    {s.age ? ` · age ${s.age}` : ''}{s.admission_date ? ` · admitted ${s.admission_date}` : ''}
                                </p>
                            </div>
                        </div>
                    </section>
                    <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                        <section className="panel px-4 py-5 sm:px-5">
                            <h3 className="panel-title">Subjects</h3>
                            <ul className="mt-3 space-y-1 text-sm">
                                {profile.subjects.length ? profile.subjects.map((r, i) => (
                                    <li key={i}><strong>{r.subject_name}</strong> ({r.subject_code}) — {r.requirement}, {r.status}</li>
                                )) : <li className="text-slate-500">No class curriculum configured yet.</li>}
                            </ul>
                        </section>
                        <section className="panel px-4 py-5 sm:px-5">
                            <h3 className="panel-title">Attendance</h3>
                            <p className="mt-3 text-sm">Daily register: {att.present} present · {att.absent} absent · {att.late} late · {att.excused} excused</p>
                            <p className="mt-1 text-sm">Subject periods: {period.present} present · {period.absent} absent · {period.late} late · {period.excused} excused</p>
                        </section>
                    </div>
                    <section className="panel px-4 py-5 sm:px-5">
                        <h3 className="panel-title">Results</h3>
                        <div className="mt-3 overflow-x-auto">
                            <table className="w-full min-w-[560px] text-sm">
                                <thead><tr className="text-left text-xs text-slate-500">
                                    <th className="py-2 pr-3">Subject</th><th className="py-2 pr-3">Session</th>
                                    <th className="py-2 pr-3">CA</th><th className="py-2 pr-3">Exam</th>
                                    <th className="py-2 pr-3">Total</th><th className="py-2 pr-3">Grade</th>
                                    <th className="py-2">Remarks</th>
                                </tr></thead>
                                <tbody>
                                    {profile.results.map(r => (
                                        <tr key={r.id} className="border-t border-slate-100">
                                            <td className="py-2 pr-3">{r.subject}</td>
                                            <td className="py-2 pr-3">{r.session}</td>
                                            <td className="py-2 pr-3">{r.ca_score ?? '—'}</td>
                                            <td className="py-2 pr-3">{r.exam_score ?? '—'}</td>
                                            <td className="py-2 pr-3">{r.score_state === 'scored' ? (r.score ?? '—') : r.score_state.replace('_', ' ')}</td>
                                            <td className="py-2 pr-3">{r.grade ?? '—'}</td>
                                            <td className="py-2">{r.remarks ?? ''}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            {!profile.results.length && <p className="text-sm text-slate-500">No results visible to you yet.</p>}
                        </div>
                    </section>
                </div>
            </AdminLayout>
        </>
    )
}
