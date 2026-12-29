import { Head, Link, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../../components/layout/AdminLayout'
import { Field, Input, Select } from '../../../components/ui'

const post = (url, data = {}) => router.post(url, data, { preserveScroll: true })
const PUPIL_STATUSES = ['applicant', 'admitted', 'active', 'suspended', 'withdrawn', 'transferred', 'graduated', 'archived']
const TEACHER_STATUSES = ['active', 'inactive', 'suspended', 'leave', 'transferred', 'resigned']

function Section({ title, children, hint }) {
    return (
        <section className="panel px-5 py-5">
            <h3 className="panel-title">{title}</h3>
            {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
            <div className="mt-4">{children}</div>
        </section>
    )
}

export default function PrimaryHub(props) {
    const { indicators = {}, sessions = [], events = [], classes = [], streams = [],
        teachers = [], subjects = [], curriculum = [], allocations = [], pupils = [],
        components = [], examSessions = [], examTimetable = [], transitions = [],
        secondaryInitialized, announcements = [], lessonMonitoring = {},
        auditLogs = [], alumni = [], settings = {}, correctionRequests = [], registerStates = [] } = props
    const [tab, setTab] = useState('overview')
    const sessionForm = useForm({ name: '', start_year: new Date().getFullYear(), end_year: new Date().getFullYear() + 1, start_date: '', end_date: '', activate: false })
    const termForm = useForm({ academic_session_id: sessions[0]?.id ?? '', name: 'First Term', sequence: 1, start_date: '', end_date: '', resumption_date: '', assessment_start_date: '', assessment_end_date: '', result_publication_date: '', activate: false })
    const eventForm = useForm({ title: '', category: 'holiday', starts_on: '', ends_on: '', is_school_closed: true, visibility: 'all', is_published: true, description: '' })
    const classForm = useForm({ name: '', capacity: 40 })
    const streamForm = useForm({ class_id: classes[0]?.id ?? '', name: '', capacity: '' })
    const subjectConfigForm = useForm({ class_id: classes[0]?.id ?? '', subject_id: subjects[0]?.id ?? '', is_offered: true, report_order: 1, max_score: '', pass_mark: '', scheme_of_work: '' })
    const topicForm = useForm({ subject_id: subjects[0]?.id ?? '', class_id: '', parent_id: '', term_id: '', title: '', objectives: '', resources: '', sequence: 1 })
    const componentForm = useForm({ name: '', code: '', max_score: 20, sequence: components.length + 1 })
    const timetableForm = useForm({ exam_session_id: '', class_id: classes[0]?.id ?? '', stream_id: '', subject_id: subjects[0]?.id ?? '', exam_date: '', starts_at: '09:00', ends_at: '10:00', venue: '', invigilator_teacher_id: '' })
    const announcementForm = useForm({ title: '', body: '', audience: 'all', status: 'published', target_class_id: '', target_stream_id: '', expires_at: '' })
    const settingsForm = useForm({
        admission_number_format: settings.admission_number_format ?? '',
        pin_expiry_days: settings.pin_expiry_days ?? 90,
        assessment_total: settings.assessment_total ?? 100,
        position_scope: settings.position_scope ?? 'combined',
        promotion_min_average: settings.promotion_min_average ?? 40,
        promotion_conditional_min_average: settings.promotion_conditional_min_average ?? 35,
        promotion_min_subjects_passed: settings.promotion_min_subjects_passed ?? 0,
    })
    const registerForm = useForm({ class_id: classes[0]?.id ?? '', stream_id: '', date: new Date().toISOString().slice(0, 10), status: 'locked', reason: '' })
    const affectiveForm = useForm({ exam_session_id: '', student_id: '', ratings: { punctuality: '', neatness: '', politeness: '', cooperation: '', attentiveness: '' } })
    const [alloc, setAlloc] = useState({})
    const [report, setReport] = useState({ type: 'pupils', format: 'csv', class_id: '', status: '', from: '', to: '' })
    const [promotion, setPromotion] = useState(null)
    const [promotionClass, setPromotionClass] = useState(classes[0]?.id ?? '')
    const [promotionTarget, setPromotionTarget] = useState('')
    const [decisions, setDecisions] = useState({})
    const totalMax = components.filter(c => c.is_active).reduce((sum, c) => sum + Number(c.max_score), 0)
    const activeTeachers = teachers.filter(t => t.status === 'active')
    const className = id => classes.find(c => c.id === id)?.name ?? ''
    const streamName = id => streams.find(s => s.id === id)?.name ?? ''

    const tabs = [['overview', 'Overview'], ['calendar', 'Sessions, Terms & Events'],
        ['classes', 'Classes & Class Teachers'], ['subjects', 'Subjects & Curriculum'],
        ['people', 'Teachers & Pupils'], ['assessment', 'Assessment & Exams'],
        ['promotion', 'Promotion & Transition'], ['reports', 'Reports, Settings & Audit']]

    const loadPromotion = async () => {
        const res = await fetch(`/admin/primary/classes/${promotionClass}/promotion-preview`, { headers: { Accept: 'application/json' } })
        if (!res.ok) return
        const data = await res.json()
        setPromotion(data)
        setDecisions(Object.fromEntries(data.rows.map(r => [r.student_id, r.recommendation])))
    }

    return (
        <>
            <Head title="Primary Management" />
            <AdminLayout title="Primary Management">
                <div className="space-y-5">
                    <div>
                        <p className="eyebrow">Primary module</p>
                        <h2 className="mt-1 text-[22px] font-semibold text-slate-900">Primary management</h2>
                        <p className="mt-1 text-sm text-slate-500">
                            One class teacher per stream teaches <strong>every subject configured for that stream</strong> —
                            subjects are never allocated separately in Primary.
                            {' '}<Link className="underline" href="/admin/attendance">Attendance register</Link>
                            {' · '}<Link className="underline" href="/admin/results">Results</Link>
                            {' · '}<Link className="underline" href="/admin/report-cards">Report cards</Link>
                            {' · '}<Link className="underline" href="/admin/pins">PINs</Link>
                            {' · '}<Link className="underline" href="/admin/subjects">Subject catalogue</Link>
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2" role="tablist">
                        {tabs.map(([key, label]) => (
                            <button key={key} role="tab" aria-selected={tab === key} onClick={() => setTab(key)}
                                className={tab === key ? 'btn-primary btn-sm' : 'btn-secondary btn-sm'}>{label}</button>
                        ))}
                    </div>

                    {tab === 'overview' && (<>
                        <Section title="Needs attention" hint="Correction indicators for Primary: the class teacher teaches every configured subject, so readiness is about classes, subjects, topics and completeness.">
                            <ul className="space-y-1.5 text-sm">
                                <li className={indicators.classes_without_class_teacher?.length ? 'text-amber-700 font-medium' : 'text-slate-600'}>
                                    Classes/streams without a class teacher: {indicators.classes_without_class_teacher?.join(', ') || 'none'}
                                </li>
                                <li className={indicators.classes_without_configured_subjects?.length ? 'text-amber-700 font-medium' : 'text-slate-600'}>
                                    Classes without configured subjects: {indicators.classes_without_configured_subjects?.join(', ') || 'none'}
                                </li>
                                <li className={indicators.subjects_without_curriculum_topics?.length ? 'text-amber-700 font-medium' : 'text-slate-600'}>
                                    Subjects without curriculum topics: {indicators.subjects_without_curriculum_topics?.slice(0, 6).join(', ') || 'none'}
                                </li>
                                <li>Incomplete lesson plans: {indicators.incomplete_lesson_plans ?? 0}</li>
                                <li>Attendance not marked today: {indicators.incomplete_attendance?.join(', ') || 'none'}</li>
                                <li>Incomplete scores this term: {indicators.incomplete_scores ?? 0}</li>
                                <li>Results awaiting approval: {indicators.results_awaiting_approval ?? 0}
                                    {indicators.results_awaiting_approval > 0 && <> · <Link className="underline" href="/level-admin/ops">Review queue</Link></>}
                                </li>
                            </ul>
                        </Section>
                        <Section title="Classes" hint="Population, gender split, configured subjects, attendance and performance are live figures.">
                            <div className="overflow-x-auto"><table className="table">
                                <thead><tr><th>Class</th><th>Pupils</th><th>Boys / Girls</th><th>Subjects</th><th>Attendance</th><th>Average</th><th>Class teacher(s)</th></tr></thead>
                                <tbody>{classes.map(c => (
                                    <tr key={c.id} className={c.is_active ? '' : 'opacity-50'}>
                                        <td>{c.name}{c.is_active ? '' : ' (archived)'}</td>
                                        <td>{c.stats?.pupils ?? 0}{c.capacity ? ` / ${c.capacity}` : ''}</td>
                                        <td>{c.stats?.boys ?? 0} / {c.stats?.girls ?? 0}</td>
                                        <td>{c.stats?.subjects_configured ?? 0}</td>
                                        <td>{c.stats?.attendance_pct !== null && c.stats?.attendance_pct !== undefined ? `${c.stats.attendance_pct}%` : '—'}</td>
                                        <td>{c.stats?.average_score ?? '—'}</td>
                                        <td>{c.stats?.class_teachers?.length
                                            ? c.stats.class_teachers.map(t => `${t.name}${t.stream_id ? ` (${streamName(t.stream_id)})` : ''}`).join(', ')
                                            : <span className="text-amber-700 font-medium">None appointed</span>}</td>
                                    </tr>
                                ))}</tbody></table></div>
                            <p className="mt-3 text-sm text-slate-600">
                                Lesson monitoring: {(lessonMonitoring.lessons ?? []).map(l => `${l.class_name} ${l.subject_name ?? ''} ${l.completion_status}: ${l.total}`).join(' · ') || 'no lesson plans yet'}
                                {lessonMonitoring.coverage?.topics ? ` · Curriculum coverage ${lessonMonitoring.coverage.taught}/${lessonMonitoring.coverage.topics} topics taught (${lessonMonitoring.coverage.pct}%)` : ''}
                            </p>
                        </Section>
                    </>)}

                    {tab === 'overview' && (<>
                        <Section title="Register lock & pupil-record corrections" hint="Lock a stream register day so it cannot be edited until you reopen it. Class teachers request basic-record corrections; nothing changes until you approve.">
                            <form className="grid gap-3 sm:grid-cols-3" onSubmit={e => { e.preventDefault(); registerForm.post('/admin/primary/attendance/register-state', { preserveScroll: true }) }}>
                                <Field label="Class"><Select value={registerForm.data.class_id} onChange={e => registerForm.setData({ ...registerForm.data, class_id: e.target.value, stream_id: '' })}>
                                    {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}</Select></Field>
                                <Field label="Stream"><Select value={registerForm.data.stream_id} onChange={e => registerForm.setData('stream_id', e.target.value)}>
                                    <option value="">Whole class</option>
                                    {streams.filter(st => String(st.class_id) === String(registerForm.data.class_id)).map(st => <option key={st.id} value={st.id}>{st.name}</option>)}</Select></Field>
                                <Field label="Date"><Input type="date" value={registerForm.data.date} onChange={e => registerForm.setData('date', e.target.value)} required /></Field>
                                <Field label="Action"><Select value={registerForm.data.status} onChange={e => registerForm.setData('status', e.target.value)}>
                                    <option value="locked">Lock register</option><option value="open">Reopen register</option></Select></Field>
                                <Field label="Reason"><Input value={registerForm.data.reason} onChange={e => registerForm.setData('reason', e.target.value)} /></Field>
                                <button className="btn-primary btn-sm min-h-11 w-fit self-end" disabled={registerForm.processing}>Apply</button>
                            </form>
                            {!!registerStates.length && (
                                <ul className="mt-3 space-y-1 text-sm">{registerStates.slice(0, 10).map(r => (
                                    <li key={r.id}>{className(r.class_id)}{r.stream_id ? ` ${streamName(r.stream_id)}` : ''} · {String(r.date).slice(0, 10)} · <span className="badge-gray">{r.status}</span>{r.reason ? ` · ${r.reason}` : ''}</li>
                                ))}</ul>
                            )}
                            {!!correctionRequests.length && (<>
                                <h4 className="mt-4 text-sm font-semibold">Correction requests from class teachers</h4>
                                <ul className="mt-2 space-y-2 text-sm">{correctionRequests.map(r => (
                                    <li key={r.id} className="rounded-lg border border-slate-200 p-3">
                                        <strong>{r.student?.first_name} {r.student?.last_name}</strong>: {r.field} “{r.current_value ?? '—'}” → “{r.requested_value}”
                                        <span className="ml-2 badge-gray">{r.status}</span>
                                        <span className="block text-slate-500">{r.reason} · requested by {r.teacher?.first_name} {r.teacher?.last_name}</span>
                                        {r.status === 'pending' && (
                                            <span className="mt-2 flex gap-2">
                                                <button className="btn-primary btn-sm min-h-11" onClick={() => post(`/admin/primary/correction-requests/${r.id}/decide`, { decision: 'approved' })}>Approve</button>
                                                <button className="btn-secondary btn-sm min-h-11" onClick={() => post(`/admin/primary/correction-requests/${r.id}/decide`, { decision: 'rejected' })}>Reject</button>
                                            </span>
                                        )}
                                    </li>
                                ))}</ul>
                            </>)}
                        </Section>
                    </>)}

                    {tab === 'calendar' && (<>
                        <Section title="Academic sessions" hint="One active session at a time in Primary; closing preserves history.">
                            <ul className="space-y-2 text-sm">{sessions.map(s => (
                                <li key={s.id} className="flex flex-wrap items-center gap-2">
                                    <strong>{s.name}</strong><span className="badge-gray">{s.status ?? (s.is_current ? 'active' : 'closed')}</span>
                                    <span className="text-slate-500">{s.start_date ?? ''} – {s.end_date ?? ''}</span>
                                    {!s.is_current && <button className="btn-secondary btn-sm" onClick={() => post(`/admin/primary/sessions/${s.id}/activate`)}>Activate</button>}
                                    {s.status !== 'closed' && <button className="btn-ghost btn-sm text-red-600" onClick={() => post(`/admin/primary/sessions/${s.id}/close`)}>Close</button>}
                                    <span className="w-full text-xs text-slate-500">{(s.terms ?? []).map(t =>
                                        `${t.name} (${t.status ?? (t.is_current ? 'active' : 'upcoming')}${t.resumption_date ? `, resumption ${t.resumption_date}` : ''}${t.result_publication_date ? `, results ${t.result_publication_date}` : ''})`).join(' · ')}</span>
                                    {(s.terms ?? []).map(t => (
                                        <span key={t.id} className="flex gap-1">
                                            {!t.is_current && <button className="btn-ghost btn-sm" onClick={() => post(`/admin/primary/terms/${t.id}/activate`)}>Activate {t.name}</button>}
                                            {t.status !== 'closed' && <button className="btn-ghost btn-sm text-red-600" onClick={() => post(`/admin/primary/terms/${t.id}/close`)}>Close {t.name}</button>}
                                        </span>
                                    ))}
                                </li>))}</ul>
                            <form className="mt-4 grid gap-3 sm:grid-cols-3" onSubmit={e => { e.preventDefault(); sessionForm.post('/admin/primary/sessions', { preserveScroll: true }) }}>
                                <Field label="Session name" error={sessionForm.errors.name}><Input value={sessionForm.data.name} onChange={e => sessionForm.setData('name', e.target.value)} placeholder="2026/2027" /></Field>
                                <Field label="Start year"><Input type="number" value={sessionForm.data.start_year} onChange={e => sessionForm.setData('start_year', e.target.value)} /></Field>
                                <Field label="End year"><Input type="number" value={sessionForm.data.end_year} onChange={e => sessionForm.setData('end_year', e.target.value)} /></Field>
                                <Field label="Start date"><Input type="date" value={sessionForm.data.start_date} onChange={e => sessionForm.setData('start_date', e.target.value)} /></Field>
                                <Field label="End date"><Input type="date" value={sessionForm.data.end_date} onChange={e => sessionForm.setData('end_date', e.target.value)} /></Field>
                                <label className="flex items-end gap-2 text-sm"><input type="checkbox" checked={sessionForm.data.activate} onChange={e => sessionForm.setData('activate', e.target.checked)} /> Activate now</label>
                                <button className="btn-primary btn-sm w-fit" disabled={sessionForm.processing}>Create session</button>
                            </form>
                            <form className="mt-6 grid gap-3 sm:grid-cols-3" onSubmit={e => { e.preventDefault(); termForm.post('/admin/primary/terms', { preserveScroll: true }) }}>
                                <Field label="Session"><Select value={termForm.data.academic_session_id} onChange={e => termForm.setData('academic_session_id', e.target.value)}>
                                    {sessions.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>
                                <Field label="Term name"><Input value={termForm.data.name} onChange={e => termForm.setData('name', e.target.value)} /></Field>
                                <Field label="Sequence"><Input type="number" value={termForm.data.sequence} onChange={e => termForm.setData('sequence', e.target.value)} /></Field>
                                <Field label="Start"><Input type="date" value={termForm.data.start_date} onChange={e => termForm.setData('start_date', e.target.value)} /></Field>
                                <Field label="End"><Input type="date" value={termForm.data.end_date} onChange={e => termForm.setData('end_date', e.target.value)} /></Field>
                                <Field label="Resumption"><Input type="date" value={termForm.data.resumption_date} onChange={e => termForm.setData('resumption_date', e.target.value)} /></Field>
                                <Field label="Assessment starts"><Input type="date" value={termForm.data.assessment_start_date} onChange={e => termForm.setData('assessment_start_date', e.target.value)} /></Field>
                                <Field label="Assessment ends"><Input type="date" value={termForm.data.assessment_end_date} onChange={e => termForm.setData('assessment_end_date', e.target.value)} /></Field>
                                <Field label="Results published"><Input type="date" value={termForm.data.result_publication_date} onChange={e => termForm.setData('result_publication_date', e.target.value)} /></Field>
                                <button className="btn-primary btn-sm w-fit" disabled={termForm.processing}>Add term</button>
                            </form>
                        </Section>
                        <Section title="Holidays & events" hint="School-closed events block attendance marking for that day.">
                            <ul className="space-y-1.5 text-sm">{events.map(ev => (
                                <li key={ev.id} className="flex flex-wrap items-center gap-2">
                                    <strong>{ev.title}</strong><span className="badge-gray">{ev.category}</span>
                                    <span className="text-slate-500">{ev.starts_on} – {ev.ends_on}{ev.is_school_closed ? ' · school closed' : ''} · {ev.visibility}{ev.is_published ? '' : ' · unpublished'}</span>
                                    <button className="btn-ghost btn-sm text-red-600" onClick={() => router.delete(`/admin/primary/events/${ev.id}`, { preserveScroll: true })}>Delete</button>
                                </li>))}</ul>
                            <form className="mt-4 grid gap-3 sm:grid-cols-3" onSubmit={e => { e.preventDefault(); eventForm.post('/admin/primary/events', { preserveScroll: true }) }}>
                                <Field label="Title"><Input value={eventForm.data.title} onChange={e => eventForm.setData('title', e.target.value)} /></Field>
                                <Field label="Category"><Select value={eventForm.data.category} onChange={e => eventForm.setData('category', e.target.value)}>
                                    {['holiday', 'midterm', 'exam', 'event', 'meeting', 'other'].map(c => <option key={c} value={c}>{c}</option>)}</Select></Field>
                                <Field label="Visibility"><Select value={eventForm.data.visibility} onChange={e => eventForm.setData('visibility', e.target.value)}>
                                    {['all', 'teachers', 'pupils', 'admin', 'public'].map(c => <option key={c} value={c}>{c}</option>)}</Select></Field>
                                <Field label="Starts"><Input type="date" value={eventForm.data.starts_on} onChange={e => eventForm.setData('starts_on', e.target.value)} /></Field>
                                <Field label="Ends"><Input type="date" value={eventForm.data.ends_on} onChange={e => eventForm.setData('ends_on', e.target.value)} /></Field>
                                <label className="flex items-end gap-2 text-sm"><input type="checkbox" checked={eventForm.data.is_school_closed} onChange={e => eventForm.setData('is_school_closed', e.target.checked)} /> School closed</label>
                                <button className="btn-primary btn-sm w-fit" disabled={eventForm.processing}>Add event</button>
                            </form>
                        </Section>
                    </>)}

                    {tab === 'classes' && (<>
                        <Section title="Classes & streams" hint="Primary 1–6 are defaults, not hardcoded: add, rename or archive classes and add streams/arms freely.">
                            <div className="flex flex-wrap gap-2">
                                <button className="btn-secondary btn-sm" onClick={() => post('/admin/primary/classes/ensure')}>Ensure Primary 1–6</button>
                            </div>
                            <form className="mt-4 grid gap-3 sm:grid-cols-3" onSubmit={e => { e.preventDefault(); classForm.post('/admin/primary/classes', { preserveScroll: true }) }}>
                                <Field label="New class name"><Input value={classForm.data.name} onChange={e => classForm.setData('name', e.target.value)} placeholder="Primary 4" /></Field>
                                <Field label="Capacity"><Input type="number" value={classForm.data.capacity} onChange={e => classForm.setData('capacity', e.target.value)} /></Field>
                                <button className="btn-primary btn-sm w-fit self-end" disabled={classForm.processing}>Add class</button>
                            </form>
                            <form className="mt-4 grid gap-3 sm:grid-cols-4" onSubmit={e => { e.preventDefault(); post(`/admin/primary/classes/${streamForm.data.class_id}/streams`, { name: streamForm.data.name, capacity: streamForm.data.capacity || null }) }}>
                                <Field label="Class"><Select value={streamForm.data.class_id} onChange={e => streamForm.setData('class_id', e.target.value)}>
                                    {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}</Select></Field>
                                <Field label="Stream / arm"><Input value={streamForm.data.name} onChange={e => streamForm.setData('name', e.target.value)} placeholder="A" /></Field>
                                <Field label="Capacity"><Input type="number" value={streamForm.data.capacity} onChange={e => streamForm.setData('capacity', e.target.value)} /></Field>
                                <button className="btn-primary btn-sm w-fit self-end">Add stream</button>
                            </form>
                            <ul className="mt-4 space-y-2 text-sm">{classes.map(c => (
                                <li key={c.id} className="flex flex-wrap items-center gap-2">
                                    <strong>{c.name}</strong>
                                    <span className="text-slate-500">{c.stats?.pupils ?? 0} pupil(s) · capacity {c.capacity ?? '—'} · streams: {(c.stats?.streams ?? []).map(s => `${s.name} (${s.pupils})`).join(', ') || 'none'}</span>
                                    <button className="btn-ghost btn-sm" onClick={() => router.put(`/admin/primary/classes/${c.id}`, { is_active: !c.is_active }, { preserveScroll: true })}>
                                        {c.is_active ? 'Archive' : 'Reactivate'}
                                    </button>
                                    <a className="btn-ghost btn-sm" href={`/admin/primary/report?type=pupils&format=csv&class_id=${c.id}`}>Export pupils CSV</a>
                                </li>))}</ul>
                        </Section>
                        <Section title="Appoint class teacher per stream" hint="The appointee immediately teaches every subject configured for the class. Reassignment transfers access at once; history and entered marks are preserved.">
                            <div className="space-y-3">{classes.filter(c => c.is_active).map(c => {
                                const classStreams = streams.filter(s => s.class_id === c.id && s.is_active)
                                const targets = classStreams.length ? classStreams : [null]
                                return targets.map(stream => {
                                    const key = `${c.id}:${stream?.id ?? ''}`
                                    const current = (c.stats?.class_teachers ?? []).find(t => (t.stream_id ?? null) === (stream?.id ?? null))
                                        ?? (c.stats?.class_teachers ?? []).find(t => !t.stream_id)
                                    return (
                                        <div key={key} className="flex flex-wrap items-end gap-2 text-sm">
                                            <span className="w-44"><strong>{c.name}{stream ? ` ${stream.name}` : ''}</strong>
                                                <span className="block text-xs text-slate-500">{current ? `Class teacher: ${current.name}` : 'No class teacher'}</span></span>
                                            <Select value={alloc[key] ?? ''} onChange={e => setAlloc({ ...alloc, [key]: e.target.value })}>
                                                <option value="">Choose active teacher…</option>
                                                {activeTeachers.map(t => <option key={t.id} value={t.id}>{t.first_name} {t.last_name}</option>)}
                                            </Select>
                                            <button className="btn-primary btn-sm" disabled={!alloc[key]}
                                                onClick={() => post(`/admin/primary/classes/${c.id}/allocate-class-teacher`, { teacher_id: alloc[key], stream_id: stream?.id ?? null })}>
                                                Appoint
                                            </button>
                                            {current && <button className="btn-ghost btn-sm text-red-600"
                                                onClick={() => post(`/admin/primary/classes/${c.id}/allocate-class-teacher`, { teacher_id: null, stream_id: stream?.id ?? null })}>
                                                Vacate</button>}
                                        </div>
                                    )
                                })
                            })}</div>
                            <h4 className="mt-5 font-medium text-slate-800">Allocation history</h4>
                            <ul className="mt-2 space-y-1 text-sm text-slate-600">{allocations.map(a => (
                                <li key={a.id}>{a.school_class?.name}{a.stream ? ` ${a.stream.name}` : ''}: {a.previous_teacher ? `${a.previous_teacher.first_name} ${a.previous_teacher.last_name} → ` : ''}
                                    {a.teacher ? `${a.teacher.first_name} ${a.teacher.last_name}` : 'vacant'} · from {a.effective_from}{a.effective_to ? ` to ${a.effective_to}` : ''}{a.reason ? ` · ${a.reason}` : ''}</li>
                            ))}</ul>
                        </Section>
                    </>)}

                    {tab === 'subjects' && (<>
                        <Section title="Subject catalogue & per-class configuration" hint="The catalogue is shared once for Primary. Offered, report order, max score, pass mark and scheme of work are configured per class. The class teacher teaches every offered subject.">
                            <p className="text-sm text-slate-600">Catalogue: {subjects.map(s => s.name).join(', ') || 'none yet'} · <Link className="underline" href="/admin/subjects">Manage catalogue</Link></p>
                            <form className="mt-4 grid gap-3 sm:grid-cols-3" onSubmit={e => {
                                e.preventDefault()
                                post(`/admin/primary/classes/${subjectConfigForm.data.class_id}/subject-config`, {
                                    subject_id: subjectConfigForm.data.subject_id,
                                    is_offered: subjectConfigForm.data.is_offered,
                                    report_order: subjectConfigForm.data.report_order,
                                    max_score: subjectConfigForm.data.max_score || null,
                                    pass_mark: subjectConfigForm.data.pass_mark || null,
                                    scheme_of_work: subjectConfigForm.data.scheme_of_work || null,
                                })
                            }}>
                                <Field label="Class"><Select value={subjectConfigForm.data.class_id} onChange={e => subjectConfigForm.setData('class_id', e.target.value)}>
                                    {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}</Select></Field>
                                <Field label="Subject"><Select value={subjectConfigForm.data.subject_id} onChange={e => subjectConfigForm.setData('subject_id', e.target.value)}>
                                    {subjects.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>
                                <Field label="Report order"><Input type="number" value={subjectConfigForm.data.report_order} onChange={e => subjectConfigForm.setData('report_order', e.target.value)} /></Field>
                                <Field label="Max score (blank = catalogue)"><Input type="number" value={subjectConfigForm.data.max_score} onChange={e => subjectConfigForm.setData('max_score', e.target.value)} /></Field>
                                <Field label="Pass mark (blank = catalogue)"><Input type="number" value={subjectConfigForm.data.pass_mark} onChange={e => subjectConfigForm.setData('pass_mark', e.target.value)} /></Field>
                                <label className="flex items-end gap-2 text-sm"><input type="checkbox" checked={subjectConfigForm.data.is_offered} onChange={e => subjectConfigForm.setData('is_offered', e.target.checked)} /> Offered in this class</label>
                                <Field label="Scheme of work"><Input value={subjectConfigForm.data.scheme_of_work} onChange={e => subjectConfigForm.setData('scheme_of_work', e.target.value)} placeholder="Term scheme summary" /></Field>
                                <button className="btn-primary btn-sm w-fit" disabled={subjectConfigForm.processing}>Save configuration</button>
                            </form>
                            <div className="mt-4 overflow-x-auto"><table className="table">
                                <thead><tr><th>Class</th><th>Configured subjects (report order)</th></tr></thead>
                                <tbody>{classes.map(c => (
                                    <tr key={c.id}><td>{c.name}</td><td>{(c.subject_config ?? [])
                                        .filter(r => r.is_offered)
                                        .sort((a, b) => a.report_order - b.report_order)
                                        .map(r => `${subjects.find(s => s.id === r.subject_id)?.name ?? r.subject_id}${r.max_score ? ` (max ${r.max_score})` : ''}`)
                                        .join(', ') || <span className="text-amber-700">none configured</span>}</td></tr>
                                ))}</tbody></table></div>
                        </Section>
                        <Section title="Curriculum topics & subtopics" hint="Topics carry objectives, resources, sequence and term allocation; subtopics nest under a parent topic. Class-specific topics override the shared ones in indicators.">
                            <ul className="space-y-1 text-sm text-slate-600">{curriculum.map(t => (
                                <li key={t.id} className="flex flex-wrap items-center gap-2">
                                    <span>{t.parent_id ? '↳ ' : ''}<strong>{t.title}</strong> · {subjects.find(s => s.id === t.subject_id)?.name ?? ''}{t.class_id ? ` · ${className(t.class_id)}` : ' · all classes'} · seq {t.sequence}{t.objectives ? ` · ${t.objectives}` : ''}</span>
                                    <button className="btn-ghost btn-sm text-red-600" onClick={() => router.delete(`/admin/primary/curriculum/${t.id}`, { preserveScroll: true })}>Delete</button>
                                </li>))}</ul>
                            <form className="mt-4 grid gap-3 sm:grid-cols-3" onSubmit={e => {
                                e.preventDefault()
                                post('/admin/primary/curriculum', {
                                    ...topicForm.data,
                                    class_id: topicForm.data.class_id || null,
                                    parent_id: topicForm.data.parent_id || null,
                                    term_id: topicForm.data.term_id || null,
                                })
                            }}>
                                <Field label="Subject"><Select value={topicForm.data.subject_id} onChange={e => topicForm.setData('subject_id', e.target.value)}>
                                    {subjects.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>
                                <Field label="Class (optional)"><Select value={topicForm.data.class_id} onChange={e => topicForm.setData('class_id', e.target.value)}>
                                    <option value="">All classes</option>{classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}</Select></Field>
                                <Field label="Parent topic (subtopic)"><Select value={topicForm.data.parent_id} onChange={e => topicForm.setData('parent_id', e.target.value)}>
                                    <option value="">None — top-level topic</option>{curriculum.filter(t => !t.parent_id).map(t => <option key={t.id} value={t.id}>{t.title}</option>)}</Select></Field>
                                <Field label="Title"><Input value={topicForm.data.title} onChange={e => topicForm.setData('title', e.target.value)} /></Field>
                                <Field label="Objectives"><Input value={topicForm.data.objectives} onChange={e => topicForm.setData('objectives', e.target.value)} /></Field>
                                <Field label="Sequence"><Input type="number" value={topicForm.data.sequence} onChange={e => topicForm.setData('sequence', e.target.value)} /></Field>
                                <button className="btn-primary btn-sm w-fit">Add topic</button>
                            </form>
                        </Section>
                    </>)}

                    {tab === 'people' && (<>
                        <Section title="Teachers" hint="Deactivation blocks login and class access, preserves history, and warns about live class-teacher assignments before it proceeds.">
                            <div className="overflow-x-auto"><table className="table">
                                <thead><tr><th>Teacher</th><th>Status</th><th>Class teacher of</th><th>Change status</th></tr></thead>
                                <tbody>{teachers.map(t => (
                                    <tr key={t.id}>
                                        <td>{t.first_name} {t.last_name} <span className="text-xs text-slate-500">{t.employee_number}</span></td>
                                        <td><span className="badge-gray">{t.status}</span></td>
                                        <td>{t.warnings?.join(', ') || '—'}</td>
                                        <td><Select value="" onChange={e => {
                                            const status = e.target.value
                                            if (!status) return
                                            const force = status !== 'active' && t.warnings?.length
                                                ? window.confirm(`This teacher is class teacher of ${t.warnings.join(', ')}. Proceed? Those streams will need a new class teacher; history is preserved.`)
                                                : false
                                            if (status !== 'active' && t.warnings?.length && !force) return
                                            post(`/admin/primary/teachers/${t.id}/status`, { status, force })
                                        }}>
                                            <option value="">Set status…</option>
                                            {TEACHER_STATUSES.map(s => <option key={s} value={s}>{s}</option>)}
                                        </Select></td>
                                    </tr>
                                ))}</tbody></table></div>
                            <p className="mt-2 text-sm text-slate-600">Register teachers in <Link className="underline" href="/admin/teachers">Teachers</Link>.</p>
                        </Section>
                        <Section title="Pupils" hint="Admission numbers are permanent and never reused. Returning pupils reactivate their existing record — no duplicates. Stream transfers preserve scores.">
                            <div className="overflow-x-auto"><table className="table">
                                <thead><tr><th>Pupil</th><th>Admission No</th><th>Class</th><th>Status</th><th>Actions</th></tr></thead>
                                <tbody>{pupils.map(p => (
                                    <tr key={p.id}>
                                        <td>{p.first_name} {p.last_name}</td>
                                        <td>{p.admission_number}</td>
                                        <td>{p.class?.name ?? '—'}{p.stream ? ` ${p.stream.name}` : ''}</td>
                                        <td><span className="badge-gray">{p.status}</span></td>
                                        <td className="flex flex-wrap gap-1">
                                            <Select value="" onChange={e => e.target.value && post(`/admin/primary/pupils/${p.id}/status`, { status: e.target.value })}>
                                                <option value="">Set status…</option>
                                                {PUPIL_STATUSES.map(s => <option key={s} value={s}>{s}</option>)}
                                            </Select>
                                            <Select value="" onChange={e => e.target.value && post(`/admin/primary/pupils/${p.id}/transfer`, { class_id: e.target.value })}>
                                                <option value="">Transfer to…</option>
                                                {classes.filter(c => c.id !== p.class_id).map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                                            </Select>
                                            {p.status !== 'active' && p.class_id && (
                                                <button className="btn-ghost btn-sm" onClick={() => post(`/admin/primary/pupils/${p.id}/return`, { class_id: p.class_id, stream_id: p.stream_id })}>
                                                    Reactivate (returning)
                                                </button>
                                            )}
                                        </td>
                                    </tr>
                                ))}</tbody></table></div>
                            {alumni.length > 0 && <p className="mt-3 text-sm text-slate-600">Alumni/archive: {alumni.map(a => `${a.first_name} ${a.last_name} (${a.status})`).join(', ')}</p>}
                        </Section>
                    </>)}

                    {tab === 'assessment' && (<>
                        <Section title="Assessment components" hint={`Components must total the configured assessment total (${settings.assessment_total ?? 100}). Current active total: ${totalMax}.`}>
                            <ul className="space-y-1.5 text-sm">{components.map(c => (
                                <li key={c.id} className="flex items-center gap-2">
                                    <strong>{c.name}</strong><span className="text-slate-500">{c.code} · max {c.max_score} · seq {c.sequence}{c.is_active ? '' : ' · inactive'}</span>
                                    {c.is_active && <button className="btn-ghost btn-sm text-red-600" onClick={() => router.delete(`/admin/primary/assessment-components/${c.id}`, { preserveScroll: true })}>Deactivate</button>}
                                </li>))}</ul>
                            <form className="mt-4 grid gap-3 sm:grid-cols-4" onSubmit={e => { e.preventDefault(); componentForm.post('/admin/primary/assessment-components', { preserveScroll: true }) }}>
                                <Field label="Name"><Input value={componentForm.data.name} onChange={e => componentForm.setData('name', e.target.value)} /></Field>
                                <Field label="Code"><Input value={componentForm.data.code} onChange={e => componentForm.setData('code', e.target.value)} placeholder="classwork" /></Field>
                                <Field label="Max score"><Input type="number" value={componentForm.data.max_score} onChange={e => componentForm.setData('max_score', e.target.value)} /></Field>
                                <Field label="Sequence"><Input type="number" value={componentForm.data.sequence} onChange={e => componentForm.setData('sequence', e.target.value)} /></Field>
                                <button className="btn-primary btn-sm w-fit" disabled={componentForm.processing}>Save component</button>
                            </form>
                            <p className="mt-2 text-xs text-slate-500">Score states: a genuine zero is scored 0; absent, exempt and not-applicable carry no score and are excluded from totals; missing blocks submission.</p>
                        </Section>
                        <Section title="Exam timetable" hint="Conflicts are refused: same class/stream, venue, or invigilator double-booked at overlapping times.">
                            <ul className="space-y-1.5 text-sm">{examTimetable.map(e => (
                                <li key={e.id} className="flex flex-wrap items-center gap-2">
                                    <strong>{e.exam_date?.slice(0, 10)} {String(e.starts_at).slice(0, 5)}–{String(e.ends_at).slice(0, 5)}</strong>
                                    <span>{e.school_class?.name}{e.stream ? ` ${e.stream.name}` : ''} · {e.subject?.name}{e.venue ? ` · ${e.venue}` : ''}{e.invigilator ? ` · ${e.invigilator.first_name} ${e.invigilator.last_name}` : ''}</span>
                                    <button className="btn-ghost btn-sm text-red-600" onClick={() => router.delete(`/admin/primary/exam-timetable/${e.id}`, { preserveScroll: true })}>Delete</button>
                                </li>))}</ul>
                            <form className="mt-4 grid gap-3 sm:grid-cols-4" onSubmit={ev => {
                                ev.preventDefault()
                                post('/admin/primary/exam-timetable', {
                                    ...timetableForm.data,
                                    exam_session_id: timetableForm.data.exam_session_id || null,
                                    stream_id: timetableForm.data.stream_id || null,
                                    invigilator_teacher_id: timetableForm.data.invigilator_teacher_id || null,
                                })
                            }}>
                                <Field label="Class"><Select value={timetableForm.data.class_id} onChange={e => timetableForm.setData('class_id', e.target.value)}>
                                    {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}</Select></Field>
                                <Field label="Stream (optional)"><Select value={timetableForm.data.stream_id} onChange={e => timetableForm.setData('stream_id', e.target.value)}>
                                    <option value="">Whole class</option>
                                    {streams.filter(s => String(s.class_id) === String(timetableForm.data.class_id)).map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>
                                <Field label="Subject"><Select value={timetableForm.data.subject_id} onChange={e => timetableForm.setData('subject_id', e.target.value)}>
                                    {subjects.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>
                                <Field label="Date"><Input type="date" value={timetableForm.data.exam_date} onChange={e => timetableForm.setData('exam_date', e.target.value)} /></Field>
                                <Field label="Starts"><Input type="time" value={timetableForm.data.starts_at} onChange={e => timetableForm.setData('starts_at', e.target.value)} /></Field>
                                <Field label="Ends"><Input type="time" value={timetableForm.data.ends_at} onChange={e => timetableForm.setData('ends_at', e.target.value)} /></Field>
                                <Field label="Venue"><Input value={timetableForm.data.venue} onChange={e => timetableForm.setData('venue', e.target.value)} /></Field>
                                <Field label="Invigilator"><Select value={timetableForm.data.invigilator_teacher_id} onChange={e => timetableForm.setData('invigilator_teacher_id', e.target.value)}>
                                    <option value="">None</option>{activeTeachers.map(t => <option key={t.id} value={t.id}>{t.first_name} {t.last_name}</option>)}</Select></Field>
                                <button className="btn-primary btn-sm w-fit">Add entry</button>
                            </form>
                        </Section>
                        <Section title="Report cards" hint="Whole-class PDF/print, publish and unpublish per exam session. Published versions and snapshots are preserved. PINs are reused from the PINs page.">
                            <ul className="space-y-2 text-sm">{examSessions.map(s => (
                                <li key={s.id} className="flex flex-wrap items-center gap-2">
                                    <strong>{s.name}</strong><span className="text-slate-500">{s.class?.name}</span>
                                    <a className="btn-secondary btn-sm" href={`/admin/primary/exam-sessions/${s.id}/report-cards/pdf`}>Whole-class PDF</a>
                                    <a className="btn-ghost btn-sm" href={`/admin/primary/exam-sessions/${s.id}/report-cards/pdf?print=1`} target="_blank" rel="noreferrer">Print</a>
                                    <button className="btn-primary btn-sm" onClick={() => post(`/admin/primary/exam-sessions/${s.id}/report-cards/publish`, { action: 'publish' })}>Publish all</button>
                                    <button className="btn-ghost btn-sm text-red-600" onClick={() => post(`/admin/primary/exam-sessions/${s.id}/report-cards/publish`, { action: 'unpublish' })}>Unpublish all</button>
                                </li>))}</ul>
                            <form className="mt-5 grid gap-3 sm:grid-cols-3" onSubmit={e => { e.preventDefault(); affectiveForm.post('/admin/primary/report-cards/affective', { preserveScroll: true }) }}>
                                <Field label="Affective ratings — exam session"><Select required value={affectiveForm.data.exam_session_id} onChange={e => affectiveForm.setData('exam_session_id', e.target.value)}>
                                    <option value="">Choose…</option>{examSessions.map(s => <option key={s.id} value={s.id}>{s.name} — {s.class?.name}</option>)}</Select></Field>
                                <Field label="Pupil"><Select required value={affectiveForm.data.student_id} onChange={e => affectiveForm.setData('student_id', e.target.value)}>
                                    <option value="">Choose…</option>{pupils.filter(p => p.status === 'active').map(p => <option key={p.id} value={p.id}>{p.first_name} {p.last_name} ({className(p.class_id)})</option>)}</Select></Field>
                                {Object.keys(affectiveForm.data.ratings).map(trait => (
                                    <Field key={trait} label={trait[0].toUpperCase() + trait.slice(1)}>
                                        <Select value={affectiveForm.data.ratings[trait]} onChange={e => affectiveForm.setData('ratings', { ...affectiveForm.data.ratings, [trait]: e.target.value })}>
                                            <option value="">—</option>{['Excellent', 'Good', 'Fair', 'Needs improvement'].map(r => <option key={r} value={r}>{r}</option>)}
                                        </Select></Field>))}
                                <button className="btn-primary btn-sm w-fit">Save affective ratings</button>
                            </form>
                        </Section>
                    </>)}

                    {tab === 'promotion' && (<>
                        <Section title="Promotion preview & apply" hint={`Rules: promoted at average ≥ ${settings.promotion_min_average ?? 40}, conditional ≥ ${settings.promotion_conditional_min_average ?? 35}, at least ${settings.promotion_min_subjects_passed ?? 0} subject(s) passed. Override any pupil before applying. Primary 6 graduates.`}>
                            <div className="flex flex-wrap items-end gap-2">
                                <Field label="From class"><Select value={promotionClass} onChange={e => setPromotionClass(e.target.value)}>
                                    {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}</Select></Field>
                                <Field label="To class (promoted/conditional)"><Select value={promotionTarget} onChange={e => setPromotionTarget(e.target.value)}>
                                    <option value="">Choose…</option>{classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}</Select></Field>
                                <button className="btn-secondary btn-sm" onClick={loadPromotion}>Preview</button>
                            </div>
                            {promotion && (
                                <>
                                    <p className="mt-3 text-sm text-slate-600">{promotion.class.name} · {promotion.exam_session?.name ?? 'no exam session yet'}</p>
                                    <div className="mt-2 overflow-x-auto"><table className="table">
                                        <thead><tr><th>Pupil</th><th>Average</th><th>Passed</th><th>Recommendation</th><th>Decision (override)</th></tr></thead>
                                        <tbody>{promotion.rows.map(r => (
                                            <tr key={r.student_id}>
                                                <td>{r.pupil} <span className="text-xs text-slate-500">{r.admission_number}</span></td>
                                                <td>{r.average ?? '—'}</td>
                                                <td>{r.subjects_passed}/{r.subjects_scored}</td>
                                                <td>{r.recommendation}</td>
                                                <td><Select value={decisions[r.student_id] ?? r.recommendation}
                                                    onChange={e => setDecisions({ ...decisions, [r.student_id]: e.target.value })}>
                                                    {['promoted', 'conditional', 'repeated', 'graduated', 'withdrawn'].map(d => <option key={d} value={d}>{d}</option>)}
                                                </Select></td>
                                            </tr>
                                        ))}</tbody></table></div>
                                    <button className="btn-primary btn-sm mt-3" onClick={() => post(`/admin/primary/classes/${promotionClass}/promotion`, { to_class_id: promotionTarget || null, decisions })}>
                                        Apply decisions
                                    </button>
                                </>
                            )}
                        </Section>
                        <Section title="Primary 6 → Secondary transition" hint={secondaryInitialized
                            ? 'Requests wait for the Secondary administrator to accept. No Secondary records are created here.'
                            : 'Secondary is not initialized yet: requests record eligibility only.'}>
                            <ul className="space-y-1.5 text-sm">{transitions.map(t => (
                                <li key={t.id}>{t.student?.first_name} {t.student?.last_name} ({t.student?.admission_number}) from {t.from_class?.name} — <span className="badge-gray">{t.status}</span></li>
                            ))}</ul>
                            <div className="mt-3 flex flex-wrap gap-2">
                                {pupils.filter(p => /Primary\s*6/i.test(p.class?.name ?? '') && p.status === 'active').map(p => (
                                    <button key={p.id} className="btn-secondary btn-sm" onClick={() => post(`/admin/primary/pupils/${p.id}/transition`, {})}>
                                        Request transition: {p.first_name} {p.last_name}
                                    </button>
                                ))}
                            </div>
                        </Section>
                        <Section title="Announcements" hint="Target all, teachers, a class, or one stream.">
                            <ul className="space-y-1.5 text-sm">{announcements.map(a => (
                                <li key={a.id}><strong>{a.title}</strong> <span className="badge-gray">{a.status}</span>
                                    <span className="text-slate-500"> {a.audience}{a.target_class_id ? ` · ${className(a.target_class_id)}` : ''}{a.target_stream_id ? ` ${streamName(a.target_stream_id)}` : ''}</span></li>
                            ))}</ul>
                            <form className="mt-4 grid gap-3 sm:grid-cols-3" onSubmit={e => {
                                e.preventDefault()
                                post('/admin/primary/announcements', {
                                    ...announcementForm.data,
                                    target_class_id: announcementForm.data.target_class_id || null,
                                    target_stream_id: announcementForm.data.target_stream_id || null,
                                    expires_at: announcementForm.data.expires_at || null,
                                })
                            }}>
                                <Field label="Title"><Input value={announcementForm.data.title} onChange={e => announcementForm.setData('title', e.target.value)} /></Field>
                                <Field label="Body"><Input value={announcementForm.data.body} onChange={e => announcementForm.setData('body', e.target.value)} /></Field>
                                <Field label="Audience"><Select value={announcementForm.data.audience} onChange={e => announcementForm.setData('audience', e.target.value)}>
                                    {['all', 'teachers', 'pupils', 'parents'].map(a => <option key={a} value={a}>{a}</option>)}</Select></Field>
                                <Field label="Status"><Select value={announcementForm.data.status} onChange={e => announcementForm.setData('status', e.target.value)}>
                                    {['draft', 'scheduled', 'published', 'archived'].map(a => <option key={a} value={a}>{a}</option>)}</Select></Field>
                                <Field label="Target class (optional)"><Select value={announcementForm.data.target_class_id} onChange={e => announcementForm.setData('target_class_id', e.target.value)}>
                                    <option value="">All classes</option>{classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}</Select></Field>
                                <Field label="Target stream (optional)"><Select value={announcementForm.data.target_stream_id} onChange={e => announcementForm.setData('target_stream_id', e.target.value)}>
                                    <option value="">Whole class</option>
                                    {streams.filter(s => String(s.class_id) === String(announcementForm.data.target_class_id)).map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>
                                <button className="btn-primary btn-sm w-fit">Save announcement</button>
                            </form>
                        </Section>
                    </>)}

                    {tab === 'reports' && (<>
                        <Section title="Filtered reports" hint="CSV opens in Excel; PDF is print-ready.">
                            <div className="flex flex-wrap items-end gap-2">
                                <Field label="Report"><Select value={report.type} onChange={e => setReport({ ...report, type: e.target.value })}>
                                    {['pupils', 'attendance', 'results', 'classes', 'teachers'].map(t => <option key={t} value={t}>{t}</option>)}</Select></Field>
                                <Field label="Format"><Select value={report.format} onChange={e => setReport({ ...report, format: e.target.value })}>
                                    <option value="csv">CSV (Excel)</option><option value="pdf">PDF</option></Select></Field>
                                <Field label="Class"><Select value={report.class_id} onChange={e => setReport({ ...report, class_id: e.target.value })}>
                                    <option value="">All classes</option>{classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}</Select></Field>
                                <Field label="From"><Input type="date" value={report.from} onChange={e => setReport({ ...report, from: e.target.value })} /></Field>
                                <Field label="To"><Input type="date" value={report.to} onChange={e => setReport({ ...report, to: e.target.value })} /></Field>
                                <a className="btn-primary btn-sm" href={`/admin/primary/report?type=${report.type}&format=${report.format}${report.class_id ? `&class_id=${report.class_id}` : ''}${report.from ? `&from=${report.from}` : ''}${report.to ? `&to=${report.to}` : ''}`}>
                                    Download
                                </a>
                            </div>
                        </Section>
                        <Section title="Primary settings" hint="Position scope: stream ranks within the arm; combined ranks the whole class. Ties share a position (competition ranking).">
                            <form className="grid gap-3 sm:grid-cols-3" onSubmit={e => { e.preventDefault(); settingsForm.post('/admin/primary/settings', { preserveScroll: true }) }}>
                                <Field label="Admission number format"><Input value={settingsForm.data.admission_number_format} onChange={e => settingsForm.setData('admission_number_format', e.target.value)} placeholder="PRI/{YYYY}/{SEQ:3}" /></Field>
                                <Field label="PIN expiry (days)"><Input type="number" value={settingsForm.data.pin_expiry_days} onChange={e => settingsForm.setData('pin_expiry_days', e.target.value)} /></Field>
                                <Field label="Assessment total"><Input type="number" value={settingsForm.data.assessment_total} onChange={e => settingsForm.setData('assessment_total', e.target.value)} /></Field>
                                <Field label="Position scope"><Select value={settingsForm.data.position_scope} onChange={e => settingsForm.setData('position_scope', e.target.value)}>
                                    <option value="combined">Combined (whole class)</option>
                                    <option value="stream">Stream / arm</option></Select></Field>
                                <Field label="Promotion min average"><Input type="number" value={settingsForm.data.promotion_min_average} onChange={e => settingsForm.setData('promotion_min_average', e.target.value)} /></Field>
                                <Field label="Conditional min average"><Input type="number" value={settingsForm.data.promotion_conditional_min_average} onChange={e => settingsForm.setData('promotion_conditional_min_average', e.target.value)} /></Field>
                                <Field label="Min subjects passed"><Input type="number" value={settingsForm.data.promotion_min_subjects_passed} onChange={e => settingsForm.setData('promotion_min_subjects_passed', e.target.value)} /></Field>
                                <button className="btn-primary btn-sm w-fit" disabled={settingsForm.processing}>Save settings</button>
                            </form>
                        </Section>
                        <Section title="Audit log" hint="Actor, role, action, record, IP and previous/new values.">
                            <div className="overflow-x-auto"><table className="table">
                                <thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Record</th><th>IP</th><th>Change</th></tr></thead>
                                <tbody>{auditLogs.map(log => (
                                    <tr key={log.id}>
                                        <td>{log.created_at?.slice(0, 19).replace('T', ' ')}</td>
                                        <td>#{log.user_id ?? '—'} {log.actor_role ?? ''}</td>
                                        <td>{log.action}</td>
                                        <td>{log.entity_type ?? ''} {log.entity_id ?? ''}</td>
                                        <td>{log.ip_address ?? ''}</td>
                                        <td className="text-xs">{log.previous_values || log.new_values
                                            ? `${JSON.stringify(log.previous_values ?? {})} → ${JSON.stringify(log.new_values ?? {})}` : ''}</td>
                                    </tr>
                                ))}</tbody></table></div>
                        </Section>
                    </>)}

                </div>
            </AdminLayout>
        </>
    )
}
