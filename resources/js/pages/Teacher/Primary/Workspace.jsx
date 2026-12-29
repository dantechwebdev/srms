import { Head, Link, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../../components/layout/AdminLayout'
import { Field, Input, Select } from '../../../components/ui'

const post = (url, data = {}) => router.post(url, data, { preserveScroll: true })
const today = () => new Date().toISOString().slice(0, 10)

function Section({ title, hint, children }) {
    return (
        <section className="panel px-4 py-5 sm:px-5">
            <h3 className="panel-title">{title}</h3>
            {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
            <div className="mt-4">{children}</div>
        </section>
    )
}

function Avatar({ name, photo, size = 'h-11 w-11' }) {
    return photo
        ? <img src={photo} alt="" className={`${size} shrink-0 rounded-full object-cover`} />
        : <span className={`${size} flex shrink-0 items-center justify-center rounded-full text-sm font-bold text-white`} style={{ background: 'var(--ink-800)' }}>
            {(name ?? '?').split(' ').map(w => w[0]).slice(0, 2).join('')}</span>
}

export default function PrimaryWorkspace(props) {
    const { dashboard, scopes = [], selected_scope, my_stream, search, subjects = [],
        lessons, lesson_view, curriculum, activities, timetable = [],
        attendance_alerts, report_prep = [], my_correction_requests = [], profile, urls } = props
    const [tab, setTab] = useState('dashboard')
    const classId = selected_scope?.class_id
    const streamId = selected_scope?.stream_id ?? ''
    const scopeData = { class_id: classId ?? '', stream_id: streamId }
    const lessonForm = useForm({ ...scopeData, subject_id: '', curriculum_topic_id: '', topic: '', objectives: '', materials: '', activities: '', planned_on: today(), notes: '', completion_status: 'planned' })
    const activityForm = useForm({ ...scopeData, subject_id: '', kind: 'homework', title: '', instructions: '', assigned_on: today(), due_on: '', attachment: null })
    const timetableForm = useForm({ ...scopeData, subject_id: '', day_of_week: 1, period_label: '', start_time: '08:00', end_time: '08:40' })
    const prepPupilForm = useForm({ exam_session_id: '', student_id: '', comment: '', ratings: { punctuality: '', neatness: '', politeness: '', cooperation: '', attentiveness: '' } })
    const profileForm = useForm({ phone: profile?.phone ?? '', address: profile?.address ?? '', qualification: profile?.qualification ?? '', specialization: profile?.specialization ?? '', emergency_contact_name: profile?.emergency_contact_name ?? '', emergency_contact_phone: profile?.emergency_contact_phone ?? '', next_of_kin: profile?.next_of_kin ?? '', photo: null })
    const passwordForm = useForm({ current_password: '', password: '', password_confirmation: '' })
    const recoveryForm = useForm({ recovery_method: profile?.recovery_method ?? '', recovery_contact: profile?.recovery_contact ?? '' })
    const [searchText, setSearchText] = useState(search ?? '')
    const [editingLesson, setEditingLesson] = useState(null)
    const [prepComment, setPrepComment] = useState({})

    const goScope = (value) => {
        const [c, s] = value.split(':')
        router.get(urls.index, { class_id: c, stream_id: s ?? '' }, { preserveScroll: true })
    }
    const attendanceUrl = (s) => `${urls.attendance}?class_id=${s.class_id}${s.stream_id ? `&stream_id=${s.stream_id}` : ''}&date=${today()}`
    const tabs = [['dashboard', 'Dashboard'], ['stream', 'My Stream'], ['subjects', 'My Subjects'],
        ['lessons', 'Lesson Plans'], ['curriculum', 'Scheme & Curriculum'],
        ['activities', 'Homework & Activities'], ['timetable', 'Timetable'],
        ['prep', 'Report Cards'], ['news', 'Announcements & Events'], ['profile', 'My Profile']]

    return (
        <>
            <Head title="Primary Teacher Workspace" />
            <AdminLayout title="Primary Teacher Workspace">
                <div className="space-y-5">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-3">
                            <Avatar name={dashboard.teacher.full_name} photo={dashboard.teacher.photo_url} size="h-12 w-12" />
                            <div>
                                <p className="eyebrow">Primary Teacher Workspace</p>
                                <h2 className="text-[22px] font-semibold text-slate-900">{dashboard.teacher.full_name}</h2>
                                <p className="text-[13px] text-slate-500">
                                    {[dashboard.teacher.employee_number, dashboard.session?.name, dashboard.term?.name].filter(Boolean).join(' · ') || 'No current session/term set'}
                                </p>
                            </div>
                        </div>
                        {scopes.length > 1 && (
                            <Select aria-label="My stream" value={`${classId ?? ''}:${streamId}`} onChange={e => goScope(e.target.value)}>
                                {scopes.map(s => <option key={`${s.class_id}:${s.stream_id ?? ''}`} value={`${s.class_id}:${s.stream_id ?? ''}`}>{s.label}</option>)}
                            </Select>
                        )}
                    </div>

                    {!selected_scope && (
                        <div className="card p-5 text-sm text-slate-600">
                            You are not the class teacher of a Primary stream yet. Ask your Primary administrator to allocate you a class/stream — you will then teach every subject configured for it.
                        </div>
                    )}

                    <div className="flex flex-wrap gap-2" role="tablist">
                        {tabs.map(([key, label]) => (
                            <button key={key} role="tab" aria-selected={tab === key} onClick={() => setTab(key)}
                                className={`${tab === key ? 'btn-primary' : 'btn-secondary'} btn-sm min-h-11`}>{label}</button>
                        ))}
                    </div>

                    {tab === 'dashboard' && (<>
                        <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                            <Section title="My stream today" hint="One class teacher per stream teaches all subjects configured for that stream.">
                                {dashboard.scopes.length ? dashboard.scopes.map(s => (
                                    <div key={`${s.class_id}:${s.stream_id ?? ''}`} className="mb-2 rounded-lg border border-slate-200 px-3 py-3 text-sm">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span><strong>{s.label}</strong> · {s.pupils} pupil(s) · {s.subjects} subject(s)</span>
                                            {s.attendance_marked_today
                                                ? <span className="badge-green">Register marked</span>
                                                : <Link className="btn-primary btn-sm min-h-11" href={attendanceUrl(s)}>Mark attendance</Link>}
                                        </div>
                                        <p className="mt-1 text-slate-600">Today: {s.attendance_today.present} present · {s.attendance_today.absent} absent · {s.attendance_today.late} late · {s.attendance_today.excused} excused</p>
                                    </div>
                                )) : <p className="text-sm text-slate-500">No stream assigned.</p>}
                                {attendance_alerts?.register_state_today === 'locked' && (
                                    <p className="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">
                                        Today's register is locked by your administrator. Ask them to reopen it to make changes.
                                    </p>
                                )}
                                {!!attendance_alerts?.missing_days?.length && (
                                    <p className="mt-2 text-sm text-amber-700">Missing registers (last 14 days): {attendance_alerts.missing_days.join(', ')}</p>
                                )}
                                {!!attendance_alerts?.repeated_absences?.length && (
                                    <p className="mt-2 text-sm text-red-700">Repeated absences: {attendance_alerts.repeated_absences.map(r => `${r.name} (${r.absences})`).join(', ')}</p>
                                )}
                            </Section>
                            <Section title="This week's lessons">
                                {dashboard.lessons.length
                                    ? <ul className="space-y-1 text-sm">{dashboard.lessons.map(l => (
                                        <li key={l.id}>{l.planned_on} — {l.topic} <span className="badge-gray">{l.completion_status}</span></li>))}</ul>
                                    : <p className="text-sm text-slate-500">No lesson plans this week yet.</p>}
                                <div className="mt-3 flex flex-wrap gap-2">
                                    <button className="btn-secondary btn-sm min-h-11" onClick={() => setTab('lessons')}>Plan lessons</button>
                                    <Link className="btn-secondary btn-sm min-h-11" href={urls.results}>Enter scores</Link>
                                    <Link className="btn-secondary btn-sm min-h-11" href={urls.report_cards}>Report-card preparation</Link>
                                </div>
                            </Section>
                        </div>
                        <Section title="Assessment submission">
                            {dashboard.assessments.length ? dashboard.assessments.map(a => (
                                <p key={a.id} className="text-sm">{a.name} {a.is_published ? <span className="badge-green">published</span> : null}
                                    {a.submissions.length
                                        ? a.submissions.map((s, i) => <span key={i} className="ml-2 badge-gray">{s.status}{s.return_reason ? `: ${s.return_reason}` : ''}</span>)
                                        : <span className="ml-2 text-slate-500">not submitted yet</span>}
                                </p>
                            )) : <p className="text-sm text-slate-500">No assessment sessions for your class yet.</p>}
                        </Section>
                    </>)}

                    {tab === 'stream' && selected_scope && (
                        <Section title={`${selected_scope.label} — pupils`} hint="Your assigned stream only. Tap a pupil for their read-only profile.">
                            <form className="mb-3 flex gap-2" onSubmit={e => { e.preventDefault(); router.get(urls.index, { class_id: classId, stream_id: streamId, search: searchText }, { preserveScroll: true }) }}>
                                <Input aria-label="Search pupils" placeholder="Search name or admission number" value={searchText} onChange={e => setSearchText(e.target.value)} />
                                <button className="btn-secondary btn-sm min-h-11">Search</button>
                            </form>
                            <div className="overflow-x-auto">
                                <table className="table">
                                    <thead><tr><th>Pupil</th><th>Admission No</th><th>Status</th><th>Attendance</th><th>Scores</th></tr></thead>
                                    <tbody>{(my_stream?.pupils?.data ?? []).map(p => (
                                        <tr key={p.id}>
                                            <td><Link className="flex min-h-11 items-center gap-2 font-medium underline" href={`/teacher/primary/pupils/${p.id}`}>
                                                <Avatar name={p.full_name} photo={p.photo_url} size="h-9 w-9" />{p.full_name}</Link></td>
                                            <td className="font-mono text-xs">{p.admission_number}</td>
                                            <td><span className="badge-gray">{p.status}</span></td>
                                            <td className="text-sm">{p.attendance.percentage !== null ? `${p.attendance.percentage}% (${p.attendance.present}/${p.attendance.total})` : '—'}
                                                {p.attendance.absent >= 3 && <span className="ml-1 badge-red">repeated absence</span>}</td>
                                            <td className="text-sm">{p.assessment.entered} entered{p.assessment.average !== null ? ` · avg ${p.assessment.average}` : ''}</td>
                                        </tr>
                                    ))}</tbody>
                                </table>
                            </div>
                            <Pager paginator={my_stream?.pupils} />
                            <div className="mt-3 flex flex-wrap gap-2">
                                <Link className="btn-primary btn-sm min-h-11" href={attendanceUrl(selected_scope)}>Take today's register</Link>
                                <Link className="btn-secondary btn-sm min-h-11" href={urls.results}>Enter scores</Link>
                            </div>
                        </Section>
                    )}

                    {tab === 'subjects' && selected_scope && (
                        <Section title={`Subjects for ${selected_scope.class_name}`}
                            hint="Every subject configured for your class is automatically yours to teach and assess — no separate allocation. New subjects appear here as soon as your administrator configures them.">
                            {subjects.length ? (
                                <div className="overflow-x-auto"><table className="table">
                                    <thead><tr><th>#</th><th>Subject</th><th>Max score</th><th>Pass mark</th><th>Scheme of work</th></tr></thead>
                                    <tbody>{subjects.map(s => (
                                        <tr key={s.id}><td>{s.report_order || '—'}</td>
                                            <td><strong>{s.name}</strong> {s.code && <span className="badge-gray">{s.code}</span>}</td>
                                            <td>{s.max_score ?? '—'}</td><td>{s.pass_mark ?? '—'}</td>
                                            <td className="text-sm text-slate-600">{s.scheme_of_work || '—'}</td></tr>
                                    ))}</tbody>
                                </table></div>
                            ) : <p className="text-sm text-slate-500">No subjects configured for this class yet — ask your Primary administrator.</p>}
                            <Link className="btn-primary btn-sm mt-3 min-h-11" href={urls.results}>Enter scores for these subjects</Link>
                        </Section>
                    )}

                    {tab === 'lessons' && selected_scope && (
                        <Section title="Lesson plans" hint="Weekly view by default; switch to the whole term. Mark completion as you teach.">
                            <div className="mb-3 flex gap-2">
                                <Link className={`btn-sm min-h-11 ${lesson_view === 'week' ? 'btn-primary' : 'btn-secondary'}`}
                                    href={`${urls.index}?class_id=${classId}&stream_id=${streamId}&view=week`}>This week</Link>
                                <Link className={`btn-sm min-h-11 ${lesson_view === 'term' ? 'btn-primary' : 'btn-secondary'}`}
                                    href={`${urls.index}?class_id=${classId}&stream_id=${streamId}&view=term`}>Whole term</Link>
                            </div>
                            <ul className="space-y-2">{(lessons?.data ?? []).map(l => (
                                <li key={l.id} className="rounded-lg border border-slate-200 p-3 text-sm">
                                    <strong>{String(l.planned_on).slice(0, 10)} — {l.topic}</strong>
                                    {l.subject && <span className="ml-2 badge-gray">{l.subject.name}</span>}
                                    <span className="ml-2 badge-gray">{l.completion_status}</span>
                                    {l.objectives && <span className="block text-slate-600">Objectives: {l.objectives}</span>}
                                    {l.materials && <span className="block text-slate-600">Materials: {l.materials}</span>}
                                    {l.activities && <span className="block text-slate-600">Activities: {l.activities}</span>}
                                    {l.notes && <span className="block text-slate-500">Notes: {l.notes}</span>}
                                    <span className="mt-2 flex flex-wrap gap-2">
                                        {['completed', 'partial', 'postponed', 'planned'].map(s => (
                                            <button key={s} className="btn-ghost btn-sm min-h-11"
                                                onClick={() => router.put(`/teacher/primary/lessons/${l.id}`, { completion_status: s }, { preserveScroll: true })}>
                                                Mark {s}</button>
                                        ))}
                                        <button className="btn-ghost btn-sm min-h-11" onClick={() => { setEditingLesson(l); lessonForm.setData({ ...scopeData, subject_id: l.subject_id ?? '', curriculum_topic_id: l.curriculum_topic_id ?? '', topic: l.topic, objectives: l.objectives ?? '', materials: l.materials ?? '', activities: l.activities ?? '', planned_on: String(l.planned_on).slice(0, 10), notes: l.notes ?? '', completion_status: l.completion_status }) }}>Edit</button>
                                        <button className="btn-ghost btn-sm min-h-11 text-red-600" onClick={() => router.delete(`/teacher/primary/lessons/${l.id}`, { preserveScroll: true })}>Delete</button>
                                    </span>
                                </li>
                            ))}</ul>
                            <Pager paginator={lessons} />
                            <form className="mt-4 grid gap-3 sm:grid-cols-2" onSubmit={e => {
                                e.preventDefault()
                                const opts = { preserveScroll: true, onSuccess: () => { setEditingLesson(null); lessonForm.reset('topic', 'objectives', 'materials', 'activities', 'notes') } }
                                editingLesson ? lessonForm.put(`/teacher/primary/lessons/${editingLesson.id}`, opts)
                                    : lessonForm.post('/teacher/primary/lessons', opts)
                            }}>
                                <Field label="Topic" error={lessonForm.errors.topic}><Input value={lessonForm.data.topic} onChange={e => lessonForm.setData('topic', e.target.value)} required /></Field>
                                <Field label="Date"><Input type="date" value={lessonForm.data.planned_on} onChange={e => lessonForm.setData('planned_on', e.target.value)} required /></Field>
                                <Field label="Subject"><Select value={lessonForm.data.subject_id} onChange={e => lessonForm.setData('subject_id', e.target.value)}>
                                    <option value="">General</option>{subjects.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>
                                <Field label="Curriculum topic"><Select value={lessonForm.data.curriculum_topic_id} onChange={e => lessonForm.setData('curriculum_topic_id', e.target.value)}>
                                    <option value="">None</option>{(curriculum?.topics ?? []).map(t => <option key={t.id} value={t.id}>{t.subject ? `${t.subject}: ` : ''}{t.title}</option>)}</Select></Field>
                                <Field label="Objectives"><Input value={lessonForm.data.objectives ?? ''} onChange={e => lessonForm.setData('objectives', e.target.value)} /></Field>
                                <Field label="Materials"><Input value={lessonForm.data.materials ?? ''} onChange={e => lessonForm.setData('materials', e.target.value)} /></Field>
                                <Field label="Activities"><Input value={lessonForm.data.activities ?? ''} onChange={e => lessonForm.setData('activities', e.target.value)} /></Field>
                                <Field label="Notes"><Input value={lessonForm.data.notes ?? ''} onChange={e => lessonForm.setData('notes', e.target.value)} /></Field>
                                <Field label="Completion"><Select value={lessonForm.data.completion_status} onChange={e => lessonForm.setData('completion_status', e.target.value)}>
                                    {['planned', 'completed', 'partial', 'postponed'].map(s => <option key={s}>{s}</option>)}</Select></Field>
                                <span className="flex items-end gap-2">
                                    <button className="btn-primary btn-sm min-h-11" disabled={lessonForm.processing}>{editingLesson ? 'Update lesson' : 'Add lesson plan'}</button>
                                    {editingLesson && <button type="button" className="btn-secondary btn-sm min-h-11" onClick={() => setEditingLesson(null)}>Cancel</button>}
                                </span>
                            </form>
                        </Section>
                    )}

                    {tab === 'curriculum' && selected_scope && (
                        <Section title="Scheme & curriculum coverage" hint="Topics for your configured subjects. The catalogue is set by your administrator — you record coverage for your stream only.">
                            <p className="mb-3 text-sm">
                                Coverage: <strong>{curriculum?.coverage?.percent ?? '—'}%</strong> ({curriculum?.coverage?.taught} taught,{' '}
                                {curriculum?.coverage?.partial} partial, {curriculum?.coverage?.postponed} postponed of {curriculum?.coverage?.total})
                            </p>
                            <ul className="space-y-2">{(curriculum?.topics ?? []).map(t => (
                                <li key={t.id} className="rounded-lg border border-slate-200 p-3 text-sm">
                                    <strong>{t.subject ? `${t.subject} · ` : ''}#{t.sequence} {t.title}</strong>
                                    <span className="ml-2 badge-gray">{t.status.replace('_', ' ')}</span>
                                    {t.objectives && <span className="block text-slate-600">{t.objectives}</span>}
                                    {t.resources && <span className="block text-slate-500">Resources: {t.resources}</span>}
                                    {t.notes && <span className="block text-slate-500">Your notes: {t.notes}</span>}
                                    <span className="mt-2 flex flex-wrap gap-2">
                                        {['taught', 'partial', 'postponed', 'not_started'].map(s => (
                                            <button key={s} className="btn-ghost btn-sm min-h-11"
                                                onClick={() => post('/teacher/primary/curriculum-progress', { ...scopeData, curriculum_topic_id: t.id, status: s })}>
                                                {s.replace('_', ' ')}</button>
                                        ))}
                                    </span>
                                </li>
                            ))}</ul>
                            {!curriculum?.topics?.length && <p className="text-sm text-slate-500">No curriculum topics for your subjects yet — ask your administrator to add them in the Primary hub.</p>}
                        </Section>
                    )}

                    {tab === 'activities' && selected_scope && (
                        <Section title="Homework & classroom activities" hint="Pupils in your stream see these on their home page.">
                            <ul className="space-y-2">{(activities?.data ?? []).map(a => (
                                <li key={a.id} className="rounded-lg border border-slate-200 p-3 text-sm">
                                    <strong>{a.title}</strong> <span className="badge-gray">{a.kind}</span>
                                    {a.subject && <span className="ml-1 badge-gray">{a.subject.name}</span>}
                                    <span className="block text-slate-600">{a.instructions}</span>
                                    <span className="block text-xs text-slate-500">Set {String(a.assigned_on).slice(0, 10)}{a.due_on ? ` · due ${String(a.due_on).slice(0, 10)}` : ''}</span>
                                    {a.attachment_name && <a className="underline" href={`/teacher/primary/activities/${a.id}/attachment`}>{a.attachment_name}</a>}
                                    <button className="btn-ghost btn-sm min-h-11 text-red-600" onClick={() => router.delete(`/teacher/primary/activities/${a.id}`, { preserveScroll: true })}>Delete</button>
                                </li>
                            ))}</ul>
                            <Pager paginator={activities} />
                            <form className="mt-4 grid gap-3 sm:grid-cols-2" onSubmit={e => { e.preventDefault(); activityForm.post('/teacher/primary/activities', { preserveScroll: true, forceFormData: true, onSuccess: () => activityForm.reset('title', 'instructions', 'attachment') }) }}>
                                <Field label="Kind"><Select value={activityForm.data.kind} onChange={e => activityForm.setData('kind', e.target.value)}>
                                    <option value="homework">Homework</option><option value="activity">Classroom activity</option></Select></Field>
                                <Field label="Subject"><Select value={activityForm.data.subject_id} onChange={e => activityForm.setData('subject_id', e.target.value)}>
                                    <option value="">General</option>{subjects.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>
                                <Field label="Title" error={activityForm.errors.title}><Input value={activityForm.data.title} onChange={e => activityForm.setData('title', e.target.value)} required /></Field>
                                <Field label="Instructions" error={activityForm.errors.instructions}><Input value={activityForm.data.instructions} onChange={e => activityForm.setData('instructions', e.target.value)} required /></Field>
                                <Field label="Set on"><Input type="date" value={activityForm.data.assigned_on} onChange={e => activityForm.setData('assigned_on', e.target.value)} required /></Field>
                                <Field label="Due on"><Input type="date" value={activityForm.data.due_on} onChange={e => activityForm.setData('due_on', e.target.value)} /></Field>
                                <Field label="Attachment (optional)" error={activityForm.errors.attachment}>
                                    <input type="file" className="input min-h-11" onChange={e => activityForm.setData('attachment', e.target.files[0] ?? null)} /></Field>
                                <button className="btn-primary btn-sm min-h-11 w-fit self-end" disabled={activityForm.processing}>Save homework/activity</button>
                            </form>
                        </Section>
                    )}

                    {tab === 'timetable' && selected_scope && (
                        <Section title={`${selected_scope.label} class timetable`} hint="Your stream's weekly timetable. Pupils see it on their home page.">
                            {timetable.length ? (
                                <div className="overflow-x-auto"><table className="table">
                                    <thead><tr><th>Day</th><th>Time</th><th>Subject</th><th>Period</th><th /></tr></thead>
                                    <tbody>{timetable.map(e => (
                                        <tr key={e.id}><td>{e.day}</td><td>{e.start_time}–{e.end_time}</td>
                                            <td><strong>{e.subject}</strong></td><td>{e.period_label || '—'}</td>
                                            <td><button className="btn-ghost btn-sm min-h-11 text-red-600"
                                                onClick={() => router.delete(`/teacher/primary/timetable/${e.id}`, { preserveScroll: true })}>Remove</button></td></tr>
                                    ))}</tbody>
                                </table></div>
                            ) : <p className="text-sm text-slate-500">No timetable entries yet.</p>}
                            <form className="mt-4 grid gap-3 sm:grid-cols-3" onSubmit={e => { e.preventDefault(); timetableForm.post('/teacher/primary/timetable', { preserveScroll: true }) }}>
                                <Field label="Day"><Select value={timetableForm.data.day_of_week} onChange={e => timetableForm.setData('day_of_week', e.target.value)}>
                                    {['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'].map((d, i) => <option key={d} value={i + 1}>{d}</option>)}</Select></Field>
                                <Field label="Subject" error={timetableForm.errors.subject_id}><Select value={timetableForm.data.subject_id} onChange={e => timetableForm.setData('subject_id', e.target.value)} required>
                                    <option value="">Choose subject</option>{subjects.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>
                                <Field label="Period label"><Input value={timetableForm.data.period_label} onChange={e => timetableForm.setData('period_label', e.target.value)} placeholder="e.g. Period 1" /></Field>
                                <Field label="Starts"><Input type="time" value={timetableForm.data.start_time} onChange={e => timetableForm.setData('start_time', e.target.value)} required /></Field>
                                <Field label="Ends" error={timetableForm.errors.end_time}><Input type="time" value={timetableForm.data.end_time} onChange={e => timetableForm.setData('end_time', e.target.value)} required /></Field>
                                <button className="btn-primary btn-sm min-h-11 w-fit self-end" disabled={timetableForm.processing}>Add entry</button>
                            </form>
                        </Section>
                    )}

                    {tab === 'prep' && selected_scope && (
                        <Section title="Report-card preparation"
                            hint="Write the class comment, add each pupil's comment and affective ratings, then submit for administrator review. Scores are entered under Enter scores; missing scores block submission.">
                            {report_prep.length ? report_prep.map(r => (
                                <div key={r.exam_session_id} className="mb-3 rounded-lg border border-slate-200 p-3 text-sm">
                                    <strong>{r.name}</strong> · {r.pupils} pupil(s) <span className="badge-gray">{r.status.replace('_', ' ')}</span>
                                    <span className="ml-2 text-slate-500">pupil comments {r.comments_done}/{r.pupils} · affective {r.affective_done}/{r.pupils}</span>
                                    {r.return_reason && <span className="block text-amber-700">Returned: {r.return_reason}</span>}
                                    <Field label="Class-teacher comment">
                                        <Input value={prepComment[r.exam_session_id] ?? r.class_teacher_comment ?? ''}
                                            onChange={e => setPrepComment({ ...prepComment, [r.exam_session_id]: e.target.value })}
                                            placeholder="e.g. A hardworking, cheerful class this term…" />
                                    </Field>
                                    <span className="mt-2 flex flex-wrap gap-2">
                                        <button className="btn-secondary btn-sm min-h-11" onClick={() => post('/teacher/report-cards/draft',
                                            { exam_session_id: r.exam_session_id, class_id: classId, class_teacher_comment: prepComment[r.exam_session_id] ?? r.class_teacher_comment ?? '' })}>
                                            Save draft</button>
                                        <button className="btn-primary btn-sm min-h-11" onClick={() => post('/teacher/report-cards/submit',
                                            { exam_session_id: r.exam_session_id, class_id: classId, class_teacher_comment: prepComment[r.exam_session_id] ?? r.class_teacher_comment ?? '' })}>
                                            Submit preparation</button>
                                        <Link className="btn-secondary btn-sm min-h-11" href={urls.report_cards}>Preview & completeness</Link>
                                    </span>
                                </div>
                            )) : <p className="text-sm text-slate-500">No assessment sessions for your class yet.</p>}

                            <form className="mt-4 grid gap-3 sm:grid-cols-2" onSubmit={e => { e.preventDefault(); prepPupilForm.post('/teacher/primary/report-prep/pupil', { preserveScroll: true }) }}>
                                <h4 className="text-sm font-semibold sm:col-span-2">Per-pupil comment & affective ratings</h4>
                                <Field label="Assessment session"><Select value={prepPupilForm.data.exam_session_id} onChange={e => prepPupilForm.setData('exam_session_id', e.target.value)} required>
                                    <option value="">Choose session</option>{report_prep.map(r => <option key={r.exam_session_id} value={r.exam_session_id}>{r.name}</option>)}</Select></Field>
                                <Field label="Pupil"><Select value={prepPupilForm.data.student_id} onChange={e => prepPupilForm.setData('student_id', e.target.value)} required>
                                    <option value="">Choose pupil</option>{(my_stream?.pupils?.data ?? []).map(p => <option key={p.id} value={p.id}>{p.full_name}</option>)}</Select></Field>
                                <Field label="Teacher comment for this pupil"><Input value={prepPupilForm.data.comment} onChange={e => prepPupilForm.setData('comment', e.target.value)} /></Field>
                                {Object.keys(prepPupilForm.data.ratings).map(trait => (
                                    <Field key={trait} label={trait[0].toUpperCase() + trait.slice(1)}>
                                        <Select value={prepPupilForm.data.ratings[trait]}
                                            onChange={e => prepPupilForm.setData('ratings', { ...prepPupilForm.data.ratings, [trait]: e.target.value })}>
                                            <option value="">—</option>
                                            {['Excellent', 'Very Good', 'Good', 'Fair', 'Needs Improvement'].map(v => <option key={v}>{v}</option>)}
                                        </Select></Field>
                                ))}
                                <button className="btn-primary btn-sm min-h-11 w-fit self-end" disabled={prepPupilForm.processing}>Save pupil comment & ratings</button>
                            </form>

                            {!!my_correction_requests.length && (<>
                                <h4 className="mt-4 text-sm font-semibold">My pupil-record correction requests</h4>
                                <ul className="text-sm">{my_correction_requests.map(r => (
                                    <li key={r.id}>{r.student?.first_name} {r.student?.last_name}: {r.field} → “{r.requested_value}” <span className="badge-gray">{r.status}</span></li>
                                ))}</ul>
                            </>)}
                        </Section>
                    )}

                    {tab === 'news' && (
                        <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                            <Section title="Announcements">
                                {dashboard.announcements.length ? dashboard.announcements.map(a => (
                                    <article key={a.id} className="mb-3 rounded-lg border border-slate-200 p-3 text-sm">
                                        <strong>{a.title}</strong>{a.targeted && <span className="ml-2 badge-blue">your stream</span>}
                                        <p className="mt-1 whitespace-pre-wrap text-slate-600">{a.body}</p>
                                        {a.attachment_name && <p className="text-xs text-slate-500">Attachment: {a.attachment_name}</p>}
                                    </article>
                                )) : <p className="text-sm text-slate-500">No announcements for teachers right now.</p>}
                            </Section>
                            <Section title="Calendar & events">
                                {dashboard.events.length ? dashboard.events.map(e => (
                                    <p key={e.id} className="mb-2 text-sm"><strong>{e.title}</strong> <span className="badge-gray">{e.category}</span>
                                        {e.is_school_closed && <span className="ml-1 badge-red">school closed</span>}
                                        <span className="block text-slate-500">{e.starts_on}{e.ends_on !== e.starts_on ? ` – ${e.ends_on}` : ''}{e.description ? ` · ${e.description}` : ''}</span>
                                    </p>
                                )) : <p className="text-sm text-slate-500">No upcoming events published for teachers.</p>}
                            </Section>
                        </div>
                    )}

                    {tab === 'profile' && (
                        <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                            <Section title="My profile" hint="Name, employee number and stream assignment are set by your administrator.">
                                <div className="mb-3 flex items-center gap-3">
                                    <Avatar name={profile.full_name} photo={profile.photo_url} size="h-14 w-14" />
                                    <div className="text-sm">
                                        <strong>{profile.full_name}</strong>
                                        <span className="block text-slate-500">{profile.employee_number} · {profile.login_id} · {profile.email}</span>
                                        {profile.assignment && <span className="block text-slate-500">Class teacher: {profile.assignment.class_name}{profile.assignment.stream_name ? ` ${profile.assignment.stream_name}` : ''} from {profile.assignment.effective_from}</span>}
                                        <span className="block text-slate-500">{[profile.employment_type, profile.years_of_experience ? `${profile.years_of_experience} yrs experience` : null].filter(Boolean).join(' · ')}</span>
                                    </div>
                                </div>
                                <form className="grid gap-3" onSubmit={e => { e.preventDefault(); profileForm.put('/teacher/primary/profile', { preserveScroll: true, forceFormData: true }) }}>
                                    {[['phone', 'Phone'], ['address', 'Address'], ['qualification', 'Qualification'], ['specialization', 'Specialization'],
                                      ['emergency_contact_name', 'Emergency contact name'], ['emergency_contact_phone', 'Emergency contact phone'], ['next_of_kin', 'Next of kin']].map(([k, label]) => (
                                        <Field key={k} label={label} error={profileForm.errors[k]}>
                                            <Input value={profileForm.data[k] ?? ''} onChange={e => profileForm.setData(k, e.target.value)} /></Field>
                                    ))}
                                    <Field label="Photo" error={profileForm.errors.photo}>
                                        <input type="file" accept="image/*" className="input min-h-11" onChange={e => profileForm.setData('photo', e.target.files[0] ?? null)} /></Field>
                                    <button className="btn-primary btn-sm min-h-11 w-fit" disabled={profileForm.processing}>Save profile</button>
                                </form>
                            </Section>
                            <div className="space-y-5">
                                <Section title="Password">
                                    <form className="grid gap-3" onSubmit={e => { e.preventDefault(); passwordForm.post('/teacher/primary/profile/password', { preserveScroll: true, onSuccess: () => passwordForm.reset() }) }}>
                                        <Field label="Current password" error={passwordForm.errors.current_password}>
                                            <Input type="password" value={passwordForm.data.current_password} onChange={e => passwordForm.setData('current_password', e.target.value)} required /></Field>
                                        <Field label="New password" error={passwordForm.errors.password}>
                                            <Input type="password" value={passwordForm.data.password} onChange={e => passwordForm.setData('password', e.target.value)} required /></Field>
                                        <Field label="Confirm new password">
                                            <Input type="password" value={passwordForm.data.password_confirmation} onChange={e => passwordForm.setData('password_confirmation', e.target.value)} required /></Field>
                                        <button className="btn-primary btn-sm min-h-11 w-fit" disabled={passwordForm.processing}>Change password</button>
                                    </form>
                                </Section>
                                <Section title="Account recovery" hint="Where password-reset help can reach you. Saved contacts are not verified yet.">
                                    <form className="grid gap-3" onSubmit={e => { e.preventDefault(); recoveryForm.put('/teacher/primary/profile/recovery', { preserveScroll: true }) }}>
                                        <Field label="Recovery method"><Select value={recoveryForm.data.recovery_method} onChange={e => recoveryForm.setData('recovery_method', e.target.value)}>
                                            <option value="">None</option><option value="email">Email</option><option value="phone">Phone</option></Select></Field>
                                        <Field label="Recovery contact" error={recoveryForm.errors.recovery_contact}>
                                            <Input value={recoveryForm.data.recovery_contact} onChange={e => recoveryForm.setData('recovery_contact', e.target.value)} /></Field>
                                        <button className="btn-primary btn-sm min-h-11 w-fit" disabled={recoveryForm.processing}>Save recovery contact</button>
                                    </form>
                                </Section>
                            </div>
                        </div>
                    )}
                </div>
            </AdminLayout>
        </>
    )
}

function Pager({ paginator }) {
    if (!paginator?.links || paginator.last_page <= 1) return null
    return (
        <nav className="mt-3 flex flex-wrap gap-1" aria-label="Pagination">
            {paginator.links.map((l, i) => l.url
                ? <Link key={i} href={l.url} preserveScroll className={`btn-sm min-h-11 ${l.active ? 'btn-primary' : 'btn-secondary'}`}
                    dangerouslySetInnerHTML={{ __html: l.label }} />
                : <span key={i} className="btn-sm min-h-11 text-slate-400" dangerouslySetInnerHTML={{ __html: l.label }} />)}
        </nav>
    )
}
