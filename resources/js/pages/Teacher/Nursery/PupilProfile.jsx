import { Head, Link, useForm } from '@inertiajs/react'
import AdminLayout from '../../../components/layout/AdminLayout'
import { Field, Input, Select } from '../../../components/ui'

export default function PupilProfile({ profile, class: schoolClass, correction_fields = [], my_requests = [] }) {
    const pupil = profile.pupil
    const form = useForm({ field: 'first_name', requested_value: '', reason: '' })
    return (
        <>
            <Head title={`${pupil.full_name} — Pupil Profile`} />
            <AdminLayout title="Pupil Profile">
                <div className="space-y-5">
                    <Link className="text-sm underline" href={`/teacher/nursery?class_id=${schoolClass.id}`}>← Back to {schoolClass.name}</Link>
                    <section className="panel flex flex-wrap items-center gap-4 px-5 py-5">
                        {pupil.photo_url
                            ? <img src={pupil.photo_url} alt="" className="h-16 w-16 rounded-full object-cover" />
                            : <span className="flex h-16 w-16 items-center justify-center rounded-full text-lg font-bold text-white" style={{ background: 'var(--ink-800)' }}>
                                {pupil.full_name.split(' ').map(w => w[0]).slice(0, 2).join('')}</span>}
                        <div>
                            <h2 className="text-[22px] font-semibold text-slate-900">{pupil.full_name}</h2>
                            <p className="text-sm text-slate-500">
                                {pupil.class_name} · <span className="font-mono">{pupil.admission_number}</span> · {pupil.status}
                                {pupil.age !== null && pupil.age !== undefined ? ` · age ${pupil.age}` : ''}
                                {pupil.admission_date ? ` · admitted ${pupil.admission_date}` : ''}
                            </p>
                            <p className="mt-1 text-xs text-slate-400">Read-only. Guardian and medical details stay with your administrator — request a correction below if basic details look wrong.</p>
                        </div>
                    </section>

                    <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                        <section className="panel px-5 py-5">
                            <h3 className="panel-title">Attendance</h3>
                            <p className="mt-2 text-sm">
                                Present {profile.attendance_summary.present} · Absent {profile.attendance_summary.absent} ·{' '}
                                Late {profile.attendance_summary.late} · Excused {profile.attendance_summary.excused}
                            </p>
                            <ul className="mt-3 space-y-1 text-sm">
                                {profile.attendance_history.slice(0, 15).map(a => (
                                    <li key={a.id}>{a.date} — <span className="badge-gray">{a.status}</span>{a.remarks ? ` · ${a.remarks}` : ''}</li>
                                ))}
                            </ul>
                            {!profile.attendance_history.length && <p className="mt-2 text-sm text-slate-500">No attendance recorded yet.</p>}
                        </section>

                        <section className="panel px-5 py-5">
                            <h3 className="panel-title">Development & assessment</h3>
                            <p className="mt-2 text-sm">
                                Milestones: {Object.entries(profile.milestone_progress).map(([k, v]) => `${k} ${v}`).join(' · ') || 'none marked yet'}
                            </p>
                            <ul className="mt-3 space-y-1 text-sm">
                                {profile.observations.map(o => (
                                    <li key={o.id}>{o.observed_on} — {o.learning_area}
                                        {o.rating && <span className="ml-1 badge-gray">{o.rating}</span>}
                                        <span className="ml-1 badge-gray">{o.status}</span></li>
                                ))}
                            </ul>
                            <ul className="mt-3 space-y-1 text-sm">
                                {profile.results.map(r => (
                                    <li key={r.id}>{r.session} · {r.subject}: {r.is_absent ? 'absent' : `${r.score ?? '—'}${r.grade ? ` (${r.grade})` : ''}`}</li>
                                ))}
                            </ul>
                            {!profile.results.length && <p className="mt-2 text-sm text-slate-500">No assessment marks yet.</p>}
                        </section>
                    </div>

                    <section className="panel px-5 py-5">
                        <h3 className="panel-title">Enrollment history</h3>
                        <ul className="mt-2 space-y-1 text-sm">
                            {profile.enrollments.map(e => (
                                <li key={e.id}>Session #{e.academic_session_id} · class #{e.class_id} · {e.status}
                                    {e.enrolled_on ? ` · from ${String(e.enrolled_on).slice(0, 10)}` : ''}
                                    {e.left_on ? ` · left ${String(e.left_on).slice(0, 10)}` : ''}
                                    {e.is_returning ? ' · returning' : ''}</li>
                            ))}
                        </ul>
                        {!profile.enrollments.length && <p className="text-sm text-slate-500">No enrollment rows yet.</p>}
                    </section>

                    <section className="panel px-5 py-5">
                        <h3 className="panel-title">Request a record correction</h3>
                        <form className="mt-3 grid gap-3 sm:grid-cols-3" onSubmit={e => {
                            e.preventDefault()
                            form.post(`/teacher/nursery/pupils/${pupil.id}/correction-requests`, { preserveScroll: true, onSuccess: () => form.reset('requested_value', 'reason') })
                        }}>
                            <Field label="Field"><Select value={form.data.field} onChange={e => form.setData('field', e.target.value)}>
                                {correction_fields.map(f => <option key={f} value={f}>{f.replaceAll('_', ' ')}</option>)}</Select></Field>
                            <Field label="Correct value" error={form.errors.requested_value}>
                                <Input type={form.data.field === 'date_of_birth' ? 'date' : 'text'} value={form.data.requested_value}
                                    onChange={e => form.setData('requested_value', e.target.value)} required /></Field>
                            <Field label="Reason" error={form.errors.reason}>
                                <Input value={form.data.reason} onChange={e => form.setData('reason', e.target.value)} required /></Field>
                            <button className="btn-primary btn-sm min-h-11 w-fit" disabled={form.processing}>Send to administrator</button>
                        </form>
                        {!!my_requests.length && (
                            <ul className="mt-3 space-y-1 text-sm">{my_requests.map(r => (
                                <li key={r.id}>{r.field}: “{r.current_value ?? '—'}” → “{r.requested_value}” <span className="badge-gray">{r.status}</span>
                                    {r.decision_note ? ` · ${r.decision_note}` : ''}</li>
                            ))}</ul>
                        )}
                    </section>
                </div>
            </AdminLayout>
        </>
    )
}
