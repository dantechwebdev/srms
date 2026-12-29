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

export default function NurseryWorkspace(props) {
    const { dashboard, classes = [], selected_class, my_class, search, lessons,
        lesson_view, curriculum, subjects = [], activities, attendance_alerts,
        report_prep = [], my_correction_requests = [], profile, urls } = props
    const [tab, setTab] = useState('dashboard')
    const classId = selected_class?.id
    const lessonForm = useForm({ class_id: classId ?? '', subject_id: '', curriculum_topic_id: '', topic: '', objectives: '', materials: '', activities: '', planned_on: today(), notes: '', completion_status: 'planned' })
    const activityForm = useForm({ class_id: classId ?? '', subject_id: '', kind: 'homework', title: '', instructions: '', assigned_on: today(), due_on: '', attachment: null })
    const profileForm = useForm({ phone: profile?.phone ?? '', address: profile?.address ?? '', qualification: profile?.qualification ?? '', specialization: profile?.specialization ?? '', emergency_contact_name: profile?.emergency_contact_name ?? '', emergency_contact_phone: profile?.emergency_contact_phone ?? '', next_of_kin: profile?.next_of_kin ?? '', photo: null })
    const passwordForm = useForm({ current_password: '', password: '', password_confirmation: '' })
    const recoveryForm = useForm({ recovery_method: profile?.recovery_method ?? '', recovery_contact: profile?.recovery_contact ?? '' })
    const [searchText, setSearchText] = useState(search ?? '')
    const [editingLesson, setEditingLesson] = useState(null)
    const [prepComment, setPrepComment] = useState({})

    const goClass = (id) => router.get(urls.index, { class_id: id }, { preserveScroll: true })
    const tabs = [['dashboard', 'Dashboard'], ['class', 'My Class'], ['lessons', 'Lesson Plans'],
        ['curriculum', 'Curriculum'], ['activities', 'Activities & Homework'],
        ['prep', 'Report Cards'], ['news', 'Announcements & Events'], ['profile', 'My Profile']]

    return (
        <>
            <Head title="Nursery Teacher Workspace" />
            <AdminLayout title="Nursery Teacher Workspace">
                <div className="space-y-5">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-3">
                            <Avatar name={dashboard.teacher.full_name} photo={dashboard.teacher.photo_url} size="h-12 w-12" />
                            <div>
                                <p className="eyebrow">Early Years Teacher Workspace</p>
                                <h2 className="text-[22px] font-semibold text-slate-900">{dashboard.teacher.full_name}</h2>
                                <p className="text-[13px] text-slate-500">
                                    {[dashboard.teacher.employee_number, dashboard.session?.name, dashboard.term?.name].filter(Boolean).join(' · ') || 'No current session/term set'}
                                </p>
                            </div>
                        </div>
                        {classes.length > 1 && (
                            <Select aria-label="My class" value={classId ?? ''} onChange={e => goClass(e.target.value)}>
                                {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </Select>
                        )}
                    </div>

                    {!selected_class && (
                        <div className="card p-5 text-sm text-slate-600">
                            You are not the class teacher of a Nursery class yet. Ask your Nursery administrator to allocate you a class.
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
                            <Section title="My class today">
                                {dashboard.classes.length ? dashboard.classes.map(c => (
                                    <div key={c.id} className="mb-2 flex items-center justify-between rounded-lg border border-slate-200 px-3 py-3 text-sm">
                                        <span><strong>{c.name}</strong> · {c.pupils} pupil(s)</span>
                                        {c.attendance_marked_today
                                            ? <span className="badge-green">Register marked</span>
                                            : <Link className="btn-primary btn-sm min-h-11" href={`${urls.attendance}?class_id=${c.id}&date=${today()}`}>Mark attendance</Link>}
                                    </div>
                                )) : <p className="text-sm text-slate-500">No class assigned.</p>}
                                <p className="mt-2 text-sm text-slate-600">
                                    Today: {dashboard.attendance_today.present} present · {dashboard.attendance_today.absent} absent ·{' '}
                                    {dashboard.attendance_today.late} late · {dashboard.attendance_today.excused} excused
                                </p>
                                {attendance_alerts?.register_state_today === 'locked' && (
                                    <p className="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">
                                        Today's register is locked by your administrator. Ask them to reopen it to make changes.
                                    </p>
                                )}
                                {!!attendance_alerts?.missing_days?.length && (
                                    <p className="mt-2 text-sm text-amber-700">
                                        Missing registers (last 14 days): {attendance_alerts.missing_days.join(', ')}
                                    </p>
                                )}
                                {!!attendance_alerts?.repeated_absences?.length && (
                                    <p className="mt-2 text-sm text-red-700">
                                        Repeated absences: {attendance_alerts.repeated_absences.map(r => `${r.name} (${r.absences})`).join(', ')}
                                    </p>
                                )}
                            </Section>
                            <Section title="This week's lessons">
                                {dashboard.lessons.length
                                    ? <ul className="space-y-1 text-sm">{dashboard.lessons.map(l => (
                                        <li key={l.id}>{l.planned_on} — {l.topic} <span className="badge-gray">{l.completion_status}</span></li>))}</ul>
                                    : <p className="text-sm text-slate-500">No lesson plans this week yet.</p>}
                                <div className="mt-3 flex flex-wrap gap-2">
                                    <button className="btn-secondary btn-sm min-h-11" onClick={() => setTab('lessons')}>Plan lessons</button>
                                    <Link className="btn-secondary btn-sm min-h-11" href={urls.observations}>Developmental observations</Link>
                                    <Link className="btn-secondary btn-sm min-h-11" href={urls.results}>Continuous assessment</Link>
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

                    {tab === 'class' && selected_class && (
                        <Section title={`${selected_class.name} — pupils`} hint="Your assigned class only. Tap a pupil for their read-only profile.">
                            <form className="mb-3 flex gap-2" onSubmit={e => { e.preventDefault(); router.get(urls.index, { class_id: classId, search: searchText }, { preserveScroll: true }) }}>
                                <Input aria-label="Search pupils" placeholder="Search name or admission number" value={searchText} onChange={e => setSearchText(e.target.value)} />
                                <button className="btn-secondary btn-sm min-h-11">Search</button>
                            </form>
                            <div className="overflow-x-auto">
                                <table className="table">
                                    <thead><tr><th>Pupil</th><th>Admission No</th><th>Status</th><th>Attendance</th><th>Assessment</th><th>Observations</th></tr></thead>
                                    <tbody>{(my_class?.pupils?.data ?? []).map(p => (
                                        <tr key={p.id}>
                                            <td><Link className="flex min-h-11 items-center gap-2 font-medium underline" href={`/teacher/nursery/pupils/${p.id}`}>
                                                <Avatar name={p.full_name} photo={p.photo_url} size="h-9 w-9" />{p.full_name}</Link></td>
                                            <td className="font-mono text-xs">{p.admission_number}</td>
                                            <td><span className="badge-gray">{p.status}</span></td>
                                            <td className="text-sm">{p.attendance.percentage !== null ? `${p.attendance.percentage}% (${p.attendance.present}/${p.attendance.total})` : '—'}
                                                {p.attendance.absent >= 3 && <span className="ml-1 badge-red">repeated absence</span>}</td>
                                            <td className="text-sm">{p.assessment.entered} entered{p.assessment.average !== null ? ` · avg ${p.assessment.average}` : ''}</td>
                                            <td>{p.observations}</td>
                                        </tr>
                                    ))}</tbody>
                                </table>
                            </div>
                            <Pager paginator={my_class?.pupils} />
                            <div className="mt-3 flex flex-wrap gap-2">
                                <Link className="btn-primary btn-sm min-h-11" href={`${urls.attendance}?class_id=${classId}&date=${today()}`}>Take today's register</Link>
                                <Link className="btn-secondary btn-sm min-h-11" href={`${urls.observations}?class_id=${classId}`}>Observations & milestones</Link>
                            </div>
                        </Section>
                    )}

                    {tab === 'lessons' && selected_class && (
                        <Section title="Lesson plans" hint="Weekly view by default; switch to the whole term. Mark completion as you teach.">
                            <div className="mb-3 flex gap-2">
                                <Link className={`btn-sm min-h-11 ${lesson_view === 'week' ? 'btn-primary' : 'btn-secondary'}`}
                                    href={`${urls.index}?class_id=${classId}&view=week`}>This week</Link>
                                <Link className={`btn-sm min-h-11 ${lesson_view === 'term' ? 'btn-primary' : 'btn-secondary'}`}
                                    href={`${urls.index}?class_id=${classId}&view=term`}>Whole term</Link>
                            </div>
                            <ul className="space-y-2">{(lessons?.data ?? []).map(l => (
                                <li key={l.id} className="rounded-lg border border-slate-200 p-3 text-sm">
                                    <strong>{l.planned_on} — {l.topic}</strong>
                                    {l.subject && <span className="ml-2 badge-gray">{l.subject.name}</span>}
                                    <span className="ml-2 badge-gray">{l.completion_status}</span>
                                    {l.objectives && <span className="block text-slate-600">Objectives: {l.objectives}</span>}
                                    {l.materials && <span className="block text-slate-600">Materials: {l.materials}</span>}
                                    {l.activities && <span className="block text-slate-600">Activities: {l.activities}</span>}
                                    {l.notes && <span className="block text-slate-500">Notes: {l.notes}</span>}
                                    <span className="mt-2 flex flex-wrap gap-2">
                                        {['completed', 'partial', 'postponed', 'planned'].map(s => (
                                            <button key={s} className="btn-ghost btn-sm min-h-11"
                                                onClick={() => router.put(`/teacher/nursery/lessons/${l.id}`, { completion_status: s }, { preserveScroll: true })}>
                                                Mark {s}</button>
                                        ))}
                                        <button className="btn-ghost btn-sm min-h-11" onClick={() => { setEditingLesson(l); lessonForm.setData({ ...l, subject_id: l.subject_id ?? '', curriculum_topic_id: l.curriculum_topic_id ?? '', planned_on: String(l.planned_on).slice(0, 10) }) }}>Edit</button>
                                        <button className="btn-ghost btn-sm min-h-11 text-red-600" onClick={() => router.delete(`/teacher/nursery/lessons/${l.id}`, { preserveScroll: true })}>Delete</button>
                                    </span>
                                </li>
                            ))}</ul>
                            <Pager paginator={lessons} />
                            <form className="mt-4 grid gap-3 sm:grid-cols-2" onSubmit={e => {
                                e.preventDefault()
                                const opts = { preserveScroll: true, onSuccess: () => { setEditingLesson(null); lessonForm.reset('topic', 'objectives', 'materials', 'activities', 'notes') } }
                                editingLesson ? lessonForm.put(`/teacher/nursery/lessons/${editingLesson.id}`, opts)
                                    : lessonForm.post('/teacher/nursery/lessons', opts)
                            }}>
                                <Field label="Topic" error={lessonForm.errors.topic}><Input value={lessonForm.data.topic} onChange={e => lessonForm.setData('topic', e.target.value)} required /></Field>
                                <Field label="Date"><Input type="date" value={lessonForm.data.planned_on} onChange={e => lessonForm.setData('planned_on', e.target.value)} required /></Field>
                                <Field label="Subject"><Select value={lessonForm.data.subject_id} onChange={e => lessonForm.setData('subject_id', e.target.value)}>
                                    <option value="">General / play-based</option>{subjects.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>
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

                    {tab === 'curriculum' && selected_class && (
                        <Section title="Curriculum coverage" hint="The catalogue is set by your administrator — you record coverage for your class only.">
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
                                                onClick={() => post('/teacher/nursery/curriculum-progress', { class_id: classId, curriculum_topic_id: t.id, status: s })}>
                                                {s.replace('_', ' ')}</button>
                                        ))}
                                    </span>
                                </li>
                            ))}</ul>
                            {!curriculum?.topics?.length && <p className="text-sm text-slate-500">No curriculum topics yet — ask your administrator to add them in the Nursery hub.</p>}
                        </Section>
                    )}

                    {tab === 'activities' && selected_class && (
                        <Section title="Classroom activities & homework" hint="Pupils in your class see these on their home page.">
                            <ul className="space-y-2">{(activities?.data ?? []).map(a => (
                                <li key={a.id} className="rounded-lg border border-slate-200 p-3 text-sm">
                                    <strong>{a.title}</strong> <span className="badge-gray">{a.kind}</span>
                                    {a.subject && <span className="ml-1 badge-gray">{a.subject.name}</span>}
                                    <span className="block text-slate-600">{a.instructions}</span>
                                    <span className="block text-xs text-slate-500">Set {String(a.assigned_on).slice(0, 10)}{a.due_on ? ` · due ${String(a.due_on).slice(0, 10)}` : ''}</span>
                                    {a.attachment_name && <a className="underline" href={`/teacher/nursery/activities/${a.id}/attachment`}>{a.attachment_name}</a>}
                                    <button className="btn-ghost btn-sm min-h-11 text-red-600" onClick={() => router.delete(`/teacher/nursery/activities/${a.id}`, { preserveScroll: true })}>Delete</button>
                                </li>
                            ))}</ul>
                            <Pager paginator={activities} />
                            <form className="mt-4 grid gap-3 sm:grid-cols-2" onSubmit={e => { e.preventDefault(); activityForm.post('/teacher/nursery/activities', { preserveScroll: true, forceFormData: true, onSuccess: () => activityForm.reset('title', 'instructions', 'attachment') }) }}>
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
                                <button className="btn-primary btn-sm min-h-11 w-fit self-end" disabled={activityForm.processing}>Save activity</button>
                            </form>
                        </Section>
                    )}

                    {tab === 'prep' && selected_class && (
                        <Section title="Report-card preparation" hint="Review attendance in My Class, write your class-teacher comment, preview, then submit for administrator review.">
                            {report_prep.length ? report_prep.map(r => (
                                <div key={r.exam_session_id} className="mb-3 rounded-lg border border-slate-200 p-3 text-sm">
                                    <strong>{r.name}</strong> · {r.pupils} pupil(s) <span className="badge-gray">{r.status.replace('_', ' ')}</span>
                                    {r.return_reason && <span className="block text-amber-700">Returned: {r.return_reason}</span>}
                                    <Field label="Class-teacher comment / remarks">
                                        <Input value={prepComment[r.exam_session_id] ?? r.class_teacher_comment ?? ''}
                                            onChange={e => setPrepComment({ ...prepComment, [r.exam_session_id]: e.target.value })}
                                            placeholder="e.g. A confident, happy class this term…" />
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
                                        <strong>{a.title}</strong>{a.targeted && <span className="ml-2 badge-blue">your class</span>}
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
                            <Section title="My profile" hint="Name, employee number and class assignment are set by your administrator.">
                                <div className="mb-3 flex items-center gap-3">
                                    <Avatar name={profile.full_name} photo={profile.photo_url} size="h-14 w-14" />
                                    <div className="text-sm">
                                        <strong>{profile.full_name}</strong>
                                        <span className="block text-slate-500">{profile.employee_number} · {profile.login_id} · {profile.email}</span>
                                        {profile.assignment && <span className="block text-slate-500">Class teacher: {profile.assignment.class_name} from {profile.assignment.effective_from}</span>}
                                        <span className="block text-slate-500">{[profile.employment_type, profile.years_of_experience ? `${profile.years_of_experience} yrs experience` : null].filter(Boolean).join(' · ')}</span>
                                    </div>
                                </div>
                                <form className="grid gap-3" onSubmit={e => { e.preventDefault(); profileForm.put('/teacher/nursery/profile', { preserveScroll: true, forceFormData: true }) }}>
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
                                    <form className="grid gap-3" onSubmit={e => { e.preventDefault(); passwordForm.post('/teacher/nursery/profile/password', { preserveScroll: true, onSuccess: () => passwordForm.reset() }) }}>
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
                                    <form className="grid gap-3" onSubmit={e => { e.preventDefault(); recoveryForm.put('/teacher/nursery/profile/recovery', { preserveScroll: true }) }}>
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
