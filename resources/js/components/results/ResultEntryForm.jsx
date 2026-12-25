import { Head, Link, useForm } from '@inertiajs/react'
import AdminLayout from '../layout/AdminLayout'

/**
 * Score-entry sheet shared by the admin and teacher screens. URLs come from
 * the server (`urls.save`, `urls.back`) — see AttendanceRegister for why.
 */
export default function ResultEntryForm({ session, subject, students, existing, streamId, urls, header, locked: lockedProp = false }) {
    const initEntries = () => Object.fromEntries(
        students.map(s => [s.id, {
            score:     existing[s.id]?.score ?? '',
            is_absent: existing[s.id]?.is_absent ?? false,
            remarks:   existing[s.id]?.remarks ?? '',
        }])
    )

    const { data, setData, post, processing, errors } = useForm({
        exam_session_id: session.id,
        class_id:        session.class_id,
        stream_id:       streamId ?? null,
        subject_id:      subject.id,
        entries:         initEntries(),
    })

    const setEntry = (studentId, field, value) => {
        setData('entries', { ...data.entries, [studentId]: { ...data.entries[studentId], [field]: value } })
    }

    const submit = e => { e.preventDefault(); post(urls.save) }

    const passingCount = Object.values(data.entries).filter(e =>
        !e.is_absent && e.score !== '' && Number(e.score) >= subject.pass_mark
    ).length

    const locked = session.is_published || lockedProp

    return (
        <>
            <Head title={`Results — ${subject.name}`} />
            <AdminLayout title="Results Entry">
                <div className="space-y-5">
                    {header}
                <form onSubmit={submit} className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">{subject.name}</h2>
                            <p className="page-subtitle">{session.name} · Max: {subject.max_mark} · Pass: {subject.pass_mark}</p>
                        </div>
                        <div className="flex gap-3">
                            <Link href={urls.back} className="btn-secondary">← Back</Link>
                            <button type="submit" disabled={processing || locked} className="btn-primary">
                                {processing ? 'Saving…' : 'Save Results'}
                            </button>
                        </div>
                    </div>

                    {locked && (
                        <div role="status" className="px-4 py-3 bg-amber-50 border border-amber-200 rounded-lg text-sm text-amber-800">
                            These results are published and can no longer be edited.
                        </div>
                    )}
                    {errors.general && (
                        <div role="alert" className="px-4 py-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-800">{errors.general}</div>
                    )}

                    <div className="card overflow-hidden">
                        <div className="flex items-center justify-between px-5 py-3 bg-slate-50 border-b border-slate-200">
                            <span className="text-sm text-slate-600">{students.length} students</span>
                            <span className="text-sm text-green-700 font-medium">{passingCount} passing</span>
                        </div>

                        <div className="overflow-x-auto">
                            <table className="table">
                                <thead>
                                    <tr>
                                        <th className="w-8">#</th>
                                        <th>Student</th>
                                        <th className="w-32 text-center">Score / {subject.max_mark}</th>
                                        <th className="w-20 text-center">Absent</th>
                                        <th>Remarks</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {students.map((student, idx) => {
                                        const entry  = data.entries[student.id] ?? {}
                                        const score  = Number(entry.score)
                                        const passed = !entry.is_absent && entry.score !== '' && score >= subject.pass_mark
                                        const failed = !entry.is_absent && entry.score !== '' && score < subject.pass_mark

                                        return (
                                            <tr key={student.id} className={entry.is_absent ? 'opacity-40' : ''}>
                                                <td className="text-slate-400 text-xs">{idx + 1}</td>
                                                <td>
                                                    <p className="font-medium text-slate-800">{student.full_name}</p>
                                                    <p className="text-xs text-slate-400 font-mono">{student.admission_number}</p>
                                                </td>
                                                <td className="text-center">
                                                    <input type="number" min={0} max={subject.max_mark} step="0.5"
                                                        aria-label={`Score for ${student.full_name}`}
                                                        disabled={entry.is_absent || locked}
                                                        value={entry.score ?? ''}
                                                        onChange={e => setEntry(student.id, 'score', e.target.value)}
                                                        className={`input w-24 text-center font-mono ${passed ? 'border-green-300 bg-green-50' : ''} ${failed ? 'border-red-300 bg-red-50' : ''}`} />
                                                </td>
                                                <td className="text-center">
                                                    <input type="checkbox" checked={!!entry.is_absent} disabled={locked}
                                                        aria-label={`${student.full_name} absent`}
                                                        onChange={e => {
                                                            setEntry(student.id, 'is_absent', e.target.checked)
                                                            if (e.target.checked) setEntry(student.id, 'score', '')
                                                        }}
                                                        className="w-4 h-4 rounded border-slate-300 text-blue-600" />
                                                </td>
                                                <td>
                                                    <input type="text" className="input text-xs" disabled={locked}
                                                        aria-label={`Remark for ${student.full_name}`}
                                                        value={entry.remarks ?? ''}
                                                        onChange={e => setEntry(student.id, 'remarks', e.target.value)}
                                                        placeholder="Optional remark" />
                                                </td>
                                            </tr>
                                        )
                                    })}
                                </tbody>
                            </table>
                        </div>

                        <div className="flex justify-end px-5 py-4 border-t border-slate-100 bg-slate-50">
                            <button type="submit" disabled={processing || locked} className="btn-primary">
                                {processing ? 'Saving…' : 'Save Results'}
                            </button>
                        </div>
                    </div>
                </form>
                </div>
            </AdminLayout>
        </>
    )
}
