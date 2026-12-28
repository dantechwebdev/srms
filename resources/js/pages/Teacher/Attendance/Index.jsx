import AttendanceRegister from '../../../components/attendance/AttendanceRegister'
import { useLearnerTerms } from '../../../hooks/useLabels'

export default function TeacherAttendanceIndex({ classes, register, filters, urls, repeated_absences = [], my_corrections = [] }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    return (
            <AttendanceRegister
                title="My Attendance"
                subtitle="Take the register for the classes you are class teacher of."
                classes={classes}
                register={register}
                filters={filters}
                urls={urls}
                emptyClassesMessage="You are not assigned as class teacher of any class yet. Ask an administrator to assign you."
            >
            <div className="space-y-5">
                {repeated_absences.length > 0 && (
                    <section className="card p-5 border-red-200">
                        <h3 className="font-semibold text-slate-800 mb-2">Repeated absences — follow up</h3>
                        <p className="text-xs text-slate-500 mb-3">{learnerLabels} absent 3 or more times in the last 30 days in this class.</p>
                        <ul className="space-y-1.5 text-sm">
                            {repeated_absences.map(r => (
                                <li key={r.student_id} className="text-red-700">
                                    {r.name} ({r.admission_number}) — {r.absences} absences, last on {r.last_absent_on}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
                <section className="card p-5">
                    <h3 className="font-semibold text-slate-800 mb-2">My correction requests</h3>
                    <p className="text-xs text-slate-500 mb-3">
                        Changing an existing register entry queues a correction request with the original
                        preserved. It only takes effect when your Level Admin approves it.
                    </p>
                    {!my_corrections.length && <p className="text-sm text-slate-500">No correction requests yet.</p>}
                    <ul className="space-y-2 text-sm">
                        {my_corrections.map(c => (
                            <li key={c.id} className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2 last:border-0">
                                <span className="text-slate-700">
                                    {c.student} · {c.class_name} · {c.date} · {c.original_status} → {c.new_status}
                                    <span className="block text-xs text-slate-400">{c.reason}</span>
                                </span>
                                <span className={c.status === 'approved' || c.status === 'applied' ? 'badge-green text-xs' : c.status === 'rejected' ? 'badge-red text-xs' : 'badge-gray text-xs'}>
                                    {c.status}
                                </span>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
            </AttendanceRegister>
    )
}
