import { Head, Link, router, useForm } from '@inertiajs/react'
import { useMemo, useState } from 'react'
import AdminLayout from '../../../components/layout/AdminLayout'
import { Field, Input, Select } from '../../../components/ui'

const post = (url, data = {}) => router.post(url, data, { preserveScroll: true })
const STUDENT_STATUSES = ['applicant', 'admitted', 'active', 'suspended', 'withdrawn', 'transferred', 'graduated', 'archived']
const TEACHER_STATUSES = ['active', 'inactive', 'suspended', 'leave', 'transferred', 'resigned']
const sectionLabel = s => s === 'junior' ? 'Junior (JSS)' : s === 'senior' ? 'Senior (SS)' : s

function Section({ title, children, hint }) {
    return (
        <section className="panel px-5 py-5">
            <h3 className="panel-title">{title}</h3>
            {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
            <div className="mt-4">{children}</div>
        </section>
    )
}

export default function SecondaryHub(props) {
    const { indicators = {}, rules = {}, sessions = [], events = [], classes = [], streams = [],
        teachers = [], subjects = [], curriculum = [], classTeacherAllocations = [],
        subjectAllocations = [], students = [],
        transitions = [], auditLogs = [], settings = {},
        assessmentComponents = [], examSessions = [], resultSubmissions = [],
        reportPins = [], announcements = [], progressionRules = {}, progressionHistory = null } = props
    const [tab, setTab] = useState('overview')
    const sessionForm = useForm({ name: '', start_year: new Date().getFullYear(), end_year: new Date().getFullYear() + 1, start_date: '', end_date: '', activate: false })
    const termForm = useForm({ academic_session_id: sessions[0]?.id ?? '', name: 'First Term', sequence: 1, start_date: '', end_date: '', resumption_date: '', assessment_start_date: '', assessment_end_date: '', result_publication_date: '', activate: false })
    const eventForm = useForm({ title: '', category: 'holiday', starts_on: '', ends_on: '', is_school_closed: true, visibility: 'all', is_published: true, description: '', target_class_id: '', target_stream_id: '' })
    const inclinations = settings.secondary_inclinations ?? rules.inclinations ?? ['Science', 'Arts', 'Commercial', 'General']
    const classForm = useForm({ name: 'SS1', arm: 'A', custom_arm: '', inclination: 'Science', custom_inclination: '', capacity: 40 })
    const studentForm = useForm({
        first_name: '', last_name: '', middle_name: '', date_of_birth: '', gender: 'female',
        admission_date: '', class_id: classes[0]?.id ?? '', stream_id: '',
        guardian_name: '', guardian_phone: '', guardian_email: '', guardian_relationship: 'Mother',
        address: '', nationality: 'Nigerian', state_of_origin: '', previous_school: '',
        confirm_duplicate: false, photo: null,
    })
    const subjectForm = useForm({ name: '', code: '', section: 'senior', inclination: '', custom_inclination: '', category: 'core', is_compulsory: false, pass_mark: 40, max_mark: 100 })
    const configForm = useForm({ class_id: classes[0]?.id ?? '', subject_id: subjects[0]?.id ?? '', stream_id: '', requirement: 'optional', is_offered: true, report_order: 1, max_score: '', pass_mark: '', scheme_of_work: '' })
    const topicForm = useForm({ subject_id: subjects[0]?.id ?? '', class_id: '', parent_id: '', term_id: '', title: '', objectives: '', resources: '', sequence: 1 })
    const allocForm = useForm({ teacher_id: '', class_id: classes[0]?.id ?? '', subject_id: subjects[0]?.id ?? '', stream_id: '', periods_per_week: 4, force: false })
    const settingsForm = useForm({
        admission_number_format: settings.admission_number_format ?? '',
        secondary_min_subjects: settings.secondary_min_subjects ?? 8,
        secondary_max_subjects: settings.secondary_max_subjects ?? 12,
        secondary_max_periods_per_week: settings.secondary_max_periods_per_week ?? 30,
        assessment_total: settings.assessment_total ?? 100,
        secondary_subject_period_attendance: settings.secondary_subject_period_attendance ?? true,
        position_scope: settings.position_scope ?? 'combined',
        secondary_promotion_min_average: progressionRules.min_average ?? 40,
        secondary_promotion_conditional_min_average: progressionRules.conditional_min_average ?? 35,
        secondary_promotion_min_subjects_passed: progressionRules.min_subjects_passed ?? 5,
        secondary_promotion_require_compulsory_pass: !!progressionRules.require_compulsory_pass,
        secondary_inclinations_text: (settings.secondary_inclinations ?? inclinations).join(', '),
    })
    const announcementForm = useForm({ title: '', body: '', audience: 'students', status: 'published', target_class_id: '', target_stream_id: '', expires_at: '' })
    const [progClass, setProgClass] = useState('')
    const [progStream, setProgStream] = useState('')
    const [progPreview, setProgPreview] = useState(null)
    const [progDecisions, setProgDecisions] = useState({})
    const [progError, setProgError] = useState('')
    const loadPreview = async () => {
        if (!progClass) return
        setProgError('')
        const qs = progStream ? `?stream_id=${progStream}` : ''
        const res = await fetch(`/admin/secondary/classes/${progClass}/progression-preview${qs}`,
            { headers: { Accept: 'application/json' } })
        if (!res.ok) { setProgError('Could not load the progression preview.'); return }
        const data = await res.json()
        setProgPreview(data)
        const initial = {}
        for (const row of data.rows) {
            initial[row.student_id] = { decision: row.recommendation, to_stream_id: '', reason: '' }
        }
        setProgDecisions(initial)
    }
    const setDecision = (studentId, patch) =>
        setProgDecisions(prev => ({ ...prev, [studentId]: { ...prev[studentId], ...patch } }))
    const componentForm = useForm({ name: '', code: '', kind: 'ca', max_score: 10, sequence: 1, is_active: true })
    const [lifecycleReason, setLifecycleReason] = useState({})
    const [classTeacherAlloc, setClassTeacherAlloc] = useState({})
    const [curriculumStudent, setCurriculumStudent] = useState('')
    const [transferPlacement, setTransferPlacement] = useState('')
    const [eligibility, setEligibility] = useState({})
    const activeTeachers = teachers.filter(t => t.status === 'active')
    const className = id => classes.find(c => c.id === id)?.name ?? ''
    const streamName = id => streams.find(s => s.id === id)?.name ?? ''
    const subjectName = id => subjects.find(s => s.id === id)?.name ?? ''
    const teacherName = id => { const t = teachers.find(x => x.id === id); return t ? `${t.first_name} ${t.last_name}` : '' }

    const tabs = [['overview', 'Overview'], ['calendar', 'Sessions, Terms & Events'],
        ['classes', 'Classes & Class Teachers'], ['students', 'Students & Curricula'],
        ['subjects', 'Subjects & Curriculum'], ['teachers', 'Subject Teachers & Workload'],
        ['assessment', 'Assessment & Results'], ['progression', 'Progression & Announcements'],
        ['reports', 'Reports, Settings & Audit']]

    // Class curriculum for a placement, resolved server-side
    // (explicit class config + inclination inheritance). Students
    // inherit these subjects; they are never selected per student.
    const offeredFor = (classId, streamId) => {
        const cls = classes.find(c => String(c.id) === String(classId))
        const placement = (cls?.stats?.streams ?? []).find(st => String(st.id) === String(streamId))
        if (placement?.curriculum) return placement.curriculum
        if (!cls) return []
        const bySubject = {}
        for (const row of cls.subject_config ?? []) {
            const specificity = row.stream_id == null ? 0
                : String(row.stream_id) === String(streamId) ? 1 : -1
            if (specificity < 0) continue
            if (!bySubject[row.subject_id] || specificity > bySubject[row.subject_id]._s) {
                bySubject[row.subject_id] = { ...row, _s: specificity }
            }
        }
        return Object.values(bySubject).filter(r => r.is_offered)
            .sort((a, b) => a.report_order - b.report_order)
    }
    const curriculumTarget = students.find(st => String(st.id) === String(curriculumStudent))
    const placements = classes.filter(c => c.is_active).flatMap(c =>
        streams.filter(st => st.class_id === c.id && st.is_active)
            .map(st => ({ ...st, class_name: c.name, section: c.section })))
    const placementLabel = st => `${st.class_name} ${st.name}${st.inclination ? ` · ${st.inclination}` : ''}${st.arm ? ` · arm ${st.arm}` : ''}`
    const selectedPlacement = placements.find(st => String(st.id) === String(studentForm.data.stream_id))
    const currentSession = sessions.find(x => x.id === props.currentSessionId)

    return (
        <>
            <Head title="Secondary Management" />
            <AdminLayout title="Secondary Management">
                <div className="space-y-5">
                    <div>
                        <p className="eyebrow">Secondary module · Junior (JSS1–3) + Senior (SS1–3)</p>
                        <h2 className="mt-1 text-[22px] font-semibold text-slate-900">Secondary management</h2>
                        <p className="mt-1 text-sm text-slate-500">
                            The <strong>class teacher</strong> of a stream owns attendance and pastoral oversight —
                            appointing one allocates <strong>no subject</strong> and grants no result entry.
                            <strong> Subject teachers</strong> are allocated separately per subject, class and stream.
                            {' '}<Link className="underline" href="/admin/attendance">Attendance</Link>
                            {' · '}<Link className="underline" href="/admin/results">Results</Link>
                            {' · '}<Link className="underline" href="/admin/timetable">Timetable</Link>
                            {' · '}<Link className="underline" href="/admin/subjects">Subject catalogue</Link>
                            {' · '}<Link className="underline" href="/admin/import">Bulk import</Link>
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2" role="tablist">
                        {tabs.map(([key, label]) => (
                            <button key={key} role="tab" aria-selected={tab === key} onClick={() => setTab(key)}
                                className={tab === key ? 'btn-primary btn-sm' : 'btn-secondary btn-sm'}>{label}</button>
                        ))}
                    </div>

                    {tab === 'overview' && (<>
                        <Section title="Needs attention" hint={`Class curriculum: ${rules.min_subjects ?? 8}–${rules.max_subjects ?? 12} subjects per class · workload cap ${rules.max_periods_per_week ?? 30} periods/week. Students inherit subjects from their class.`}>
                            <ul className="space-y-1.5 text-sm">
                                <li className={indicators.streams_without_class_teacher?.length ? 'text-amber-700 font-medium' : 'text-slate-600'}>
                                    Streams without a class teacher: {indicators.streams_without_class_teacher?.join(', ') || 'none'}
                                </li>
                                <li className={indicators.subjects_without_subject_teacher?.length ? 'text-amber-700 font-medium' : 'text-slate-600'}>
                                    Offered subjects without a subject teacher: {indicators.subjects_without_subject_teacher?.slice(0, 8).join(', ') || 'none'}
                                    {indicators.subjects_without_subject_teacher?.length > 8 ? ` …and ${indicators.subjects_without_subject_teacher.length - 8} more` : ''}
                                </li>
                                <li>Classes without offered subjects: {indicators.classes_without_offered_subjects?.join(', ') || 'none'}</li>
                                <li>Subjects without curriculum topics: {indicators.subjects_without_curriculum_topics?.slice(0, 6).join(', ') || 'none'}</li>
                                <li className={indicators.classes_with_incomplete_curriculum?.length ? 'text-amber-700 font-medium' : 'text-slate-600'}>
                                    Classes with curriculum outside the configured size: {indicators.classes_with_incomplete_curriculum?.join(', ') || 'none'}
                                </li>
                                <li>Teachers over the workload cap: {indicators.teachers_over_workload_cap?.join(', ') || 'none'}</li>
                            </ul>
                        </Section>
                        <Section title="Classes" hint="Live population, offered subjects and class teachers per class/stream.">
                            <div className="overflow-x-auto"><table className="table">
                                <thead><tr><th>Class</th><th>Section</th><th>Students</th><th>Boys / Girls</th><th>Subjects offered</th><th>Classes (arm · inclination)</th><th>Class teacher(s)</th></tr></thead>
                                <tbody>{classes.map(c => (
                                    <tr key={c.id} className={c.is_active ? '' : 'opacity-50'}>
                                        <td>{c.name}{c.is_active ? '' : ' (archived)'}</td>
                                        <td>{sectionLabel(c.section)}</td>
                                        <td>{c.stats?.students ?? 0}{c.capacity ? ` / ${c.capacity}` : ''}</td>
                                        <td>{c.stats?.boys ?? 0} / {c.stats?.girls ?? 0}</td>
                                        <td>{c.stats?.subjects_offered ?? 0}</td>
                                        <td>{(c.stats?.streams ?? []).map(s => `${s.name}${s.inclination ? ` · ${s.inclination}` : ''}${s.arm ? ` · arm ${s.arm}` : ''} (${s.students})`).join(', ') || '—'}</td>
                                        <td>{c.stats?.class_teachers?.length
                                            ? c.stats.class_teachers.map(t => `${t.name}${t.stream_id ? ` (${streamName(t.stream_id)})` : ''}`).join(', ')
                                            : <span className="text-amber-700 font-medium">None appointed</span>}</td>
                                    </tr>
                                ))}</tbody></table></div>
                        </Section>
                        {!!transitions.length && (
                            <Section title="Primary 6 → Secondary transitions" hint="Accepting a transition does not create a Secondary student — register the student to issue their SEC admission number.">
                                <ul className="space-y-2 text-sm">{transitions.map(t => (
                                    <li key={t.id} className="flex flex-wrap items-center gap-2">
                                        <strong>{t.student?.first_name} {t.student?.last_name}</strong>
                                        <span className="text-slate-500">{t.student?.admission_number} · from {t.from_class?.name ?? 'Primary'}</span>
                                        <span className="badge-gray">{t.status}</span>
                                        {['eligible', 'pending_acceptance'].includes(t.status) && (<>
                                            <button className="btn-primary btn-sm min-h-11" onClick={() => post(`/admin/secondary/transitions/${t.id}/decide`, { decision: 'accepted' })}>Accept</button>
                                            <button className="btn-secondary btn-sm min-h-11" onClick={() => post(`/admin/secondary/transitions/${t.id}/decide`, { decision: 'rejected' })}>Reject</button>
                                        </>)}
                                    </li>))}</ul>
                            </Section>
                        )}
                    </>)}

                    {tab === 'calendar' && (<>
                        <Section title="Academic sessions" hint="One active session at a time in Secondary; closing preserves history.">
                            <ul className="space-y-2 text-sm">{sessions.map(s => (
                                <li key={s.id} className="flex flex-wrap items-center gap-2">
                                    <strong>{s.name}</strong><span className="badge-gray">{s.status ?? (s.is_current ? 'active' : 'closed')}</span>
                                    <span className="text-slate-500">{s.start_date ?? ''} – {s.end_date ?? ''}</span>
                                    {!s.is_current && <button className="btn-secondary btn-sm" onClick={() => post(`/admin/secondary/sessions/${s.id}/activate`)}>Activate</button>}
                                    {s.status !== 'closed' && <button className="btn-ghost btn-sm text-red-600" onClick={() => post(`/admin/secondary/sessions/${s.id}/close`)}>Close</button>}
                                    <span className="w-full text-xs text-slate-500">{(s.terms ?? []).map(t =>
                                        `${t.name} (${t.status ?? (t.is_current ? 'active' : 'upcoming')}${t.resumption_date ? `, resumption ${t.resumption_date}` : ''}${t.result_publication_date ? `, results ${t.result_publication_date}` : ''})`).join(' · ')}</span>
                                    {(s.terms ?? []).map(t => (
                                        <span key={t.id} className="flex gap-1">
                                            {!t.is_current && <button className="btn-ghost btn-sm" onClick={() => post(`/admin/secondary/terms/${t.id}/activate`)}>Activate {t.name}</button>}
                                            {t.status !== 'closed' && <button className="btn-ghost btn-sm text-red-600" onClick={() => post(`/admin/secondary/terms/${t.id}/close`)}>Close {t.name}</button>}
                                        </span>
                                    ))}
                                </li>))}</ul>
                            <form className="mt-4 grid gap-3 sm:grid-cols-3" onSubmit={e => { e.preventDefault(); sessionForm.post('/admin/secondary/sessions', { preserveScroll: true }) }}>
                                <Field label="Session name" error={sessionForm.errors.name}><Input value={sessionForm.data.name} onChange={e => sessionForm.setData('name', e.target.value)} placeholder="2026/2027" /></Field>
                                <Field label="Start year"><Input type="number" value={sessionForm.data.start_year} onChange={e => sessionForm.setData('start_year', e.target.value)} /></Field>
                                <Field label="End year"><Input type="number" value={sessionForm.data.end_year} onChange={e => sessionForm.setData('end_year', e.target.value)} /></Field>
                                <Field label="Start date"><Input type="date" value={sessionForm.data.start_date} onChange={e => sessionForm.setData('start_date', e.target.value)} /></Field>
                                <Field label="End date"><Input type="date" value={sessionForm.data.end_date} onChange={e => sessionForm.setData('end_date', e.target.value)} /></Field>
                                <label className="flex items-end gap-2 text-sm"><input type="checkbox" checked={sessionForm.data.activate} onChange={e => sessionForm.setData('activate', e.target.checked)} /> Activate now</label>
                                <button className="btn-primary btn-sm w-fit" disabled={sessionForm.processing}>Create session</button>
                            </form>
                            <form className="mt-6 grid gap-3 sm:grid-cols-3" onSubmit={e => { e.preventDefault(); termForm.post('/admin/secondary/terms', { preserveScroll: true }) }}>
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
                                    <span className="text-slate-500">{ev.starts_on} – {ev.ends_on}{ev.is_school_closed ? ' · school closed' : ''} · {ev.visibility === 'pupils' ? 'students' : ev.visibility}{ev.is_published ? '' : ' · unpublished'}</span>
                                    <button className="btn-ghost btn-sm text-red-600" onClick={() => router.delete(`/admin/secondary/events/${ev.id}`, { preserveScroll: true })}>Delete</button>
                                </li>))}</ul>
                            <form className="mt-4 grid gap-3 sm:grid-cols-3" onSubmit={e => { e.preventDefault(); eventForm.post('/admin/secondary/events', { preserveScroll: true }) }}>
                                <Field label="Title"><Input value={eventForm.data.title} onChange={e => eventForm.setData('title', e.target.value)} /></Field>
                                <Field label="Category"><Select value={eventForm.data.category} onChange={e => eventForm.setData('category', e.target.value)}>
                                    {['holiday', 'midterm', 'exam', 'event', 'meeting', 'other'].map(c => <option key={c} value={c}>{c}</option>)}</Select></Field>
                                <Field label="Visibility"><Select value={eventForm.data.visibility} onChange={e => eventForm.setData('visibility', e.target.value)}>
                                    {[['all', 'all'], ['teachers', 'teachers'], ['students', 'students'], ['admin', 'admin'], ['public', 'public']].map(([v, l]) => <option key={v} value={v}>{l}</option>)}</Select></Field>
                                <Field label="Target class (optional)"><Select value={eventForm.data.target_class_id}
                                    onChange={e => eventForm.setData({ ...eventForm.data, target_class_id: e.target.value, target_stream_id: '' })}>
                                    <option value="">All classes</option>
                                    {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                                </Select></Field>
                                <Field label="Target stream (optional)"><Select value={eventForm.data.target_stream_id}
                                    onChange={e => eventForm.setData('target_stream_id', e.target.value)}>
                                    <option value="">All streams</option>
                                    {streams.filter(st => String(st.class_id) === String(eventForm.data.target_class_id))
                                        .map(st => <option key={st.id} value={st.id}>{st.name}</option>)}
                                </Select></Field>
                                <Field label="Starts"><Input type="date" value={eventForm.data.starts_on} onChange={e => eventForm.setData('starts_on', e.target.value)} /></Field>
                                <Field label="Ends"><Input type="date" value={eventForm.data.ends_on} onChange={e => eventForm.setData('ends_on', e.target.value)} /></Field>
                                <label className="flex items-end gap-2 text-sm"><input type="checkbox" checked={eventForm.data.is_school_closed} onChange={e => eventForm.setData('is_school_closed', e.target.checked)} /> School closed</label>
                                <button className="btn-primary btn-sm w-fit" disabled={eventForm.processing}>Add event</button>
                            </form>
                        </Section>
                    </>)}

                    {tab === 'classes' && (<>
                        <Section title="Register a class" hint="A class is the placement unit: choose the class name, an arm (A/B/C/D suggested, or custom like Gold or Blue) and an inclination (Science, Arts, Commercial, General, or custom). SS1 may be General or specialised — your school decides. Students placed in the class inherit its curriculum.">
                            <button className="btn-secondary btn-sm" onClick={() => post('/admin/secondary/classes/ensure')}>Ensure JSS1–SS3 defaults</button>
                            <form className="mt-4 grid gap-3 sm:grid-cols-4" onSubmit={e => {
                                e.preventDefault()
                                post('/admin/secondary/classes/register', {
                                    name: classForm.data.name,
                                    arm: classForm.data.arm === 'custom' ? classForm.data.custom_arm : classForm.data.arm,
                                    inclination: classForm.data.inclination === 'custom' ? classForm.data.custom_inclination : classForm.data.inclination,
                                    capacity: classForm.data.capacity || null,
                                })
                            }}>
                                <Field label="Class name"><Select value={classForm.data.name} onChange={e => classForm.setData('name', e.target.value)}>
                                    {['JSS1', 'JSS2', 'JSS3', 'SS1', 'SS2', 'SS3'].map(n => <option key={n} value={n}>{n}</option>)}</Select></Field>
                                <Field label="Arm"><Select value={classForm.data.arm} onChange={e => classForm.setData('arm', e.target.value)}>
                                    {['A', 'B', 'C', 'D'].map(a => <option key={a} value={a}>{a}</option>)}
                                    <option value="">No arm</option>
                                    <option value="custom">Custom arm…</option></Select></Field>
                                {classForm.data.arm === 'custom' && (
                                    <Field label="Custom arm"><Input value={classForm.data.custom_arm} onChange={e => classForm.setData('custom_arm', e.target.value)} placeholder="Gold, Blue, Science A" /></Field>)}
                                <Field label="Inclination"><Select value={classForm.data.inclination} onChange={e => classForm.setData('inclination', e.target.value)}>
                                    {inclinations.map(i => <option key={i} value={i}>{i}</option>)}
                                    <option value="custom">Custom inclination…</option></Select></Field>
                                {classForm.data.inclination === 'custom' && (
                                    <Field label="Custom inclination"><Input value={classForm.data.custom_inclination} onChange={e => classForm.setData('custom_inclination', e.target.value)} placeholder="e.g. Technical" /></Field>)}
                                <Field label="Capacity"><Input type="number" value={classForm.data.capacity} onChange={e => classForm.setData('capacity', e.target.value)} /></Field>
                                <button className="btn-primary btn-sm w-fit self-end" disabled={classForm.processing}>Register class</button>
                            </form>
                            <ul className="mt-4 space-y-2 text-sm">{classes.map(c => (
                                <li key={c.id} className="flex flex-wrap items-center gap-2">
                                    <strong>{c.name}</strong><span className="badge-gray">{sectionLabel(c.section)}</span>
                                    <span className="text-slate-500">{c.stats?.students ?? 0} student(s) · classes: {(c.stats?.streams ?? []).map(s => `${s.name}${s.inclination ? ` · ${s.inclination}` : ''}${s.arm ? ` · arm ${s.arm}` : ''} (${s.students}/${s.capacity ?? '—'}, ${s.subjects_offered} subjects)`).join(', ') || 'none registered'}</span>
                                    <button className="btn-ghost btn-sm" onClick={() => router.put(`/admin/secondary/classes/${c.id}`, { is_active: !c.is_active }, { preserveScroll: true })}>
                                        {c.is_active ? 'Archive level' : 'Reactivate level'}
                                    </button>
                                    <a className="btn-ghost btn-sm" href={`/admin/secondary/report?type=students&class_id=${c.id}`}>Export students CSV</a>
                                </li>))}</ul>
                        </Section>
                        <Section title="Appoint class teacher per stream" hint="Class teacher ≠ subject teacher: this appointment gives attendance/roster authority for the stream only. It allocates no subject and grants no result entry. The teacher must be eligible for the section.">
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
                                            <Select value={classTeacherAlloc[key] ?? ''} onChange={e => setClassTeacherAlloc({ ...classTeacherAlloc, [key]: e.target.value })}>
                                                <option value="">Choose active teacher…</option>
                                                {activeTeachers.map(t => <option key={t.id} value={t.id}>{t.first_name} {t.last_name} ({(t.eligibility ?? []).join('/') || 'no section'})</option>)}
                                            </Select>
                                            <button className="btn-primary btn-sm" disabled={!classTeacherAlloc[key]}
                                                onClick={() => post(`/admin/secondary/classes/${c.id}/allocate-class-teacher`, { teacher_id: classTeacherAlloc[key], stream_id: stream?.id ?? null })}>
                                                Appoint
                                            </button>
                                            {current && <button className="btn-ghost btn-sm text-red-600"
                                                onClick={() => post(`/admin/secondary/classes/${c.id}/allocate-class-teacher`, { teacher_id: null, stream_id: stream?.id ?? null })}>
                                                Vacate</button>}
                                        </div>
                                    )
                                })
                            })}</div>
                            <h4 className="mt-5 font-medium text-slate-800">Class-teacher history</h4>
                            <ul className="mt-2 space-y-1 text-sm text-slate-600">{classTeacherAllocations.map(a => (
                                <li key={a.id}>{a.school_class?.name}{a.stream ? ` ${a.stream.name}` : ''}: {a.previous_teacher ? `${a.previous_teacher.first_name} ${a.previous_teacher.last_name} → ` : ''}
                                    {a.teacher ? `${a.teacher.first_name} ${a.teacher.last_name}` : 'vacant'} · from {a.effective_from}{a.effective_to ? ` to ${a.effective_to}` : ''}{a.reason ? ` · ${a.reason}` : ''}</li>
                            ))}</ul>
                        </Section>
                    </>)}

                    {tab === 'students' && (<>
                        <Section title="Register a student" hint="Select an existing class; arm, inclination, session and subjects are derived from it. Issues the next SEC admission number, links the guardian record, checks capacity and writes enrollment history.">
                            <form className="grid gap-3 sm:grid-cols-3" onSubmit={e => {
                                e.preventDefault()
                                studentForm.post('/admin/secondary/students', { preserveScroll: true, forceFormData: true })
                            }}>
                                <Field label="First name" error={studentForm.errors.first_name}><Input value={studentForm.data.first_name} onChange={e => studentForm.setData('first_name', e.target.value)} required /></Field>
                                <Field label="Last name"><Input value={studentForm.data.last_name} onChange={e => studentForm.setData('last_name', e.target.value)} required /></Field>
                                <Field label="Middle name"><Input value={studentForm.data.middle_name} onChange={e => studentForm.setData('middle_name', e.target.value)} /></Field>
                                <Field label="Date of birth"><Input type="date" value={studentForm.data.date_of_birth} onChange={e => studentForm.setData('date_of_birth', e.target.value)} required /></Field>
                                <Field label="Gender"><Select value={studentForm.data.gender} onChange={e => studentForm.setData('gender', e.target.value)}>
                                    <option value="female">Female</option><option value="male">Male</option><option value="other">Other</option></Select></Field>
                                <Field label="Admission date"><Input type="date" value={studentForm.data.admission_date} onChange={e => studentForm.setData('admission_date', e.target.value)} /></Field>
                                <Field label="Existing class (arm · inclination)" error={studentForm.errors.stream_id}><Select value={studentForm.data.stream_id} onChange={e => {
                                    const st = placements.find(x => String(x.id) === String(e.target.value))
                                    studentForm.setData({ ...studentForm.data, stream_id: e.target.value, class_id: st?.class_id ?? '' })
                                }}>
                                    <option value="">Select existing class…</option>
                                    {placements.map(st => <option key={st.id} value={st.id}>{placementLabel(st)}</option>)}</Select></Field>
                                {selectedPlacement && (
                                    <div className="rounded-lg border border-slate-200 p-3 text-sm sm:col-span-2">
                                        <strong>{selectedPlacement.class_name} {selectedPlacement.name}</strong>
                                        {' · arm '}{selectedPlacement.arm ?? '—'}
                                        {' · inclination '}{selectedPlacement.inclination ?? 'General'}
                                        {' · session '}{currentSession?.name ?? '—'}
                                        <span className="block text-slate-500">
                                            Subjects are inherited from this class — no subject selection:
                                            {' '}{offeredFor(selectedPlacement.class_id, selectedPlacement.id).map(r => r.name ?? subjectName(r.subject_id)).join(', ') || 'curriculum not configured yet'}
                                        </span>
                                    </div>
                                )}
                                <Field label="Passport photo (JPG/PNG/WebP, max 2 MB)"><Input type="file" accept=".jpg,.jpeg,.png,.webp" onChange={e => studentForm.setData('photo', e.target.files[0] ?? null)} /></Field>
                                <Field label="Guardian name"><Input value={studentForm.data.guardian_name} onChange={e => studentForm.setData('guardian_name', e.target.value)} required /></Field>
                                <Field label="Guardian phone"><Input value={studentForm.data.guardian_phone} onChange={e => studentForm.setData('guardian_phone', e.target.value)} required /></Field>
                                <Field label="Guardian email"><Input type="email" value={studentForm.data.guardian_email} onChange={e => studentForm.setData('guardian_email', e.target.value)} /></Field>
                                <Field label="Relationship"><Input value={studentForm.data.guardian_relationship} onChange={e => studentForm.setData('guardian_relationship', e.target.value)} required /></Field>
                                <Field label="Address"><Input value={studentForm.data.address} onChange={e => studentForm.setData('address', e.target.value)} /></Field>
                                <Field label="State of origin"><Input value={studentForm.data.state_of_origin} onChange={e => studentForm.setData('state_of_origin', e.target.value)} /></Field>
                                <Field label="Previous school"><Input value={studentForm.data.previous_school} onChange={e => studentForm.setData('previous_school', e.target.value)} /></Field>
                                <label className="flex items-end gap-2 text-sm"><input type="checkbox" checked={studentForm.data.confirm_duplicate} onChange={e => studentForm.setData('confirm_duplicate', e.target.checked)} /> Confirm not a duplicate of an existing student</label>
                                <button className="btn-primary btn-sm w-fit" disabled={studentForm.processing}>Register student</button>
                            </form>
                            <p className="mt-3 text-sm text-slate-500">Bulk registration: <Link className="underline" href="/admin/import">CSV import</Link> supports stream_name or arm + inclination for Secondary; subjects are inherited from the class.</p>
                        </Section>
                        <Section title="Students & class curricula" hint="Subjects belong to the class, not the student. To change a student's subjects, transfer them to another class — previous results are preserved.">
                            <div className="overflow-x-auto"><table className="table">
                                <thead><tr><th>Admission no.</th><th>Student</th><th>Class</th><th>Arm</th><th>Inclination</th><th>Status</th><th>Subjects (inherited)</th><th>Curriculum</th><th>Actions</th></tr></thead>
                                <tbody>{students.map(s => (
                                    <tr key={s.id}>
                                        <td>{s.admission_number}</td>
                                        <td>{s.first_name} {s.last_name}</td>
                                        <td>{s.class?.name ?? '—'}{s.stream ? ` ${s.stream.name}` : ''}</td>
                                        <td>{s.curriculum?.arm ?? s.stream?.arm ?? '—'}</td>
                                        <td>{s.curriculum?.inclination ?? s.stream?.inclination ?? '—'}</td>
                                        <td><span className="badge-gray">{s.status}</span></td>
                                        <td>{s.curriculum ? `${s.curriculum.total} (${s.curriculum.compulsory_total} compulsory, ${s.curriculum.optional_total} optional)` : '—'}</td>
                                        <td>{s.curriculum
                                            ? (s.curriculum.complete ? <span className="text-emerald-700">Complete</span>
                                                : <span className="text-amber-700">{s.curriculum.problems.join('; ')}</span>)
                                            : '—'}</td>
                                        <td className="whitespace-nowrap">
                                            <button className="btn-ghost btn-sm" onClick={() => { setCurriculumStudent(s.id); setTransferPlacement('') }}>Subjects</button>
                                            <Select value="" onChange={e => e.target.value && post(`/admin/secondary/students/${s.id}/status`, { status: e.target.value })}>
                                                <option value="">Status…</option>
                                                {STUDENT_STATUSES.map(st => <option key={st} value={st}>{st}</option>)}
                                            </Select>
                                        </td>
                                    </tr>
                                ))}</tbody></table></div>
                            {curriculumTarget && (
                                <div className="mt-5 rounded-lg border border-slate-200 p-4">
                                    <h4 className="font-medium text-slate-800">
                                        Inherited subjects — {curriculumTarget.first_name} {curriculumTarget.last_name}
                                        {' '}({curriculumTarget.class?.name}{curriculumTarget.stream ? ` ${curriculumTarget.stream.name}` : ''}
                                        {curriculumTarget.curriculum?.inclination ? ` · ${curriculumTarget.curriculum.inclination}` : ''})
                                    </h4>
                                    {(curriculumTarget.curriculum?.subjects ?? []).length === 0
                                        ? <p className="mt-2 text-sm text-amber-700">No curriculum is configured for this class yet. Configure it in Subjects &amp; Curriculum.</p>
                                        : (
                                            <div className="mt-3 grid gap-2 sm:grid-cols-3">
                                                {curriculumTarget.curriculum.subjects.map(row => (
                                                    <span key={row.subject_id} className="flex items-center gap-2 text-sm">
                                                        {row.name ?? subjectName(row.subject_id)}
                                                        <span className="badge-gray">{row.requirement}</span>
                                                        {row.inclination && <span className="badge-gray">{row.inclination}</span>}
                                                    </span>
                                                ))}
                                            </div>
                                        )}
                                    <div className="mt-4 flex flex-wrap items-end gap-2">
                                        <Field label="Transfer to class"><Select value={transferPlacement} onChange={e => setTransferPlacement(e.target.value)}>
                                            <option value="">Select existing class…</option>
                                            {placements.map(st => <option key={st.id} value={st.id}>{placementLabel(st)}</option>)}
                                        </Select></Field>
                                        <button className="btn-secondary btn-sm" disabled={!transferPlacement}
                                            onClick={() => {
                                                const st = placements.find(x => String(x.id) === String(transferPlacement))
                                                if (st) post(`/admin/secondary/students/${curriculumTarget.id}/transfer`,
                                                    { class_id: st.class_id, stream_id: st.id })
                                            }}>Transfer (inherits new curriculum)</button>
                                    </div>
                                </div>
                            )}
                        </Section>
                    </>)}

                    {tab === 'subjects' && (<>
                        <Section title="Subject catalogue (Junior / Senior)" hint="One shared catalogue for Secondary, split by section: a JSS subject cannot be offered to an SS class and vice versa. The same code may exist once per section.">
                            <p className="text-sm text-slate-600">
                                Junior: {subjects.filter(s => s.section === 'junior').map(s => `${s.name} (${s.code}${s.inclination ? ` · ${s.inclination}` : ''})`).join(', ') || 'none yet'}
                            </p>
                            <p className="mt-1 text-sm text-slate-600">
                                Senior: {subjects.filter(s => s.section === 'senior').map(s => `${s.name} (${s.code}${s.inclination ? ` · ${s.inclination}` : ''})`).join(', ') || 'none yet'}
                            </p>
                            <form className="mt-4 grid gap-3 sm:grid-cols-4" onSubmit={e => {
                                e.preventDefault()
                                post('/admin/secondary/subjects', {
                                    ...subjectForm.data,
                                    inclination: subjectForm.data.inclination === 'custom'
                                        ? subjectForm.data.custom_inclination
                                        : (subjectForm.data.inclination || null),
                                })
                            }}>
                                <Field label="Subject name"><Input value={subjectForm.data.name} onChange={e => subjectForm.setData('name', e.target.value)} required /></Field>
                                <Field label="Code"><Input value={subjectForm.data.code} onChange={e => subjectForm.setData('code', e.target.value)} required /></Field>
                                <Field label="Section"><Select value={subjectForm.data.section} onChange={e => subjectForm.setData('section', e.target.value)}>
                                    <option value="junior">Junior (JSS)</option><option value="senior">Senior (SS)</option></Select></Field>
                                <Field label="Inclination belonging"><Select value={subjectForm.data.inclination} onChange={e => subjectForm.setData('inclination', e.target.value)}>
                                    <option value="">Explicit class curriculum only</option>
                                    {inclinations.map(i => <option key={i} value={i}>{i}{i === 'General' ? ' (every inclination)' : ''}</option>)}
                                    <option value="custom">Custom inclination…</option></Select></Field>
                                {subjectForm.data.inclination === 'custom' && (
                                    <Field label="Custom inclination"><Input value={subjectForm.data.custom_inclination} onChange={e => subjectForm.setData('custom_inclination', e.target.value)} /></Field>)}
                                <Field label="Category"><Select value={subjectForm.data.category} onChange={e => subjectForm.setData('category', e.target.value)}>
                                    {['core', 'sciences', 'humanities', 'languages', 'technical', 'arts', 'sports', 'other'].map(c => <option key={c} value={c}>{c}</option>)}</Select></Field>
                                <Field label="Pass mark"><Input type="number" value={subjectForm.data.pass_mark} onChange={e => subjectForm.setData('pass_mark', e.target.value)} /></Field>
                                <Field label="Max mark"><Input type="number" value={subjectForm.data.max_mark} onChange={e => subjectForm.setData('max_mark', e.target.value)} /></Field>
                                <label className="flex items-end gap-2 text-sm"><input type="checkbox" checked={subjectForm.data.is_compulsory} onChange={e => subjectForm.setData('is_compulsory', e.target.checked)} /> Compulsory by default</label>
                                <button className="btn-primary btn-sm w-fit self-end" disabled={subjectForm.processing}>Add subject</button>
                            </form>
                        </Section>
                        <Section title="Class curriculum" hint="Subjects tagged with an inclination are inherited automatically. Use this for explicit per-class curriculum: level-wide applies to every arm/inclination; choosing a class applies to that placement only. Requirement is compulsory or optional within the class curriculum.">
                            <form className="grid gap-3 sm:grid-cols-3" onSubmit={e => {
                                e.preventDefault()
                                post(`/admin/secondary/classes/${configForm.data.class_id}/subject-config`, {
                                    subject_id: configForm.data.subject_id,
                                    stream_id: configForm.data.stream_id || null,
                                    requirement: configForm.data.requirement,
                                    is_offered: configForm.data.is_offered,
                                    report_order: configForm.data.report_order,
                                    max_score: configForm.data.max_score || null,
                                    pass_mark: configForm.data.pass_mark || null,
                                    scheme_of_work: configForm.data.scheme_of_work || null,
                                })
                            }}>
                                <Field label="Class"><Select value={configForm.data.class_id} onChange={e => configForm.setData({ ...configForm.data, class_id: e.target.value, stream_id: '' })}>
                                    {classes.map(c => <option key={c.id} value={c.id}>{c.name} ({sectionLabel(c.section)})</option>)}</Select></Field>
                                <Field label="Stream (blank = whole class)"><Select value={configForm.data.stream_id} onChange={e => configForm.setData('stream_id', e.target.value)}>
                                    <option value="">Whole class</option>
                                    {streams.filter(s => String(s.class_id) === String(configForm.data.class_id)).map(s => <option key={s.id} value={s.id}>{s.name} only</option>)}</Select></Field>
                                <Field label="Subject"><Select value={configForm.data.subject_id} onChange={e => configForm.setData('subject_id', e.target.value)}>
                                    {subjects.map(s => <option key={s.id} value={s.id}>{s.name} ({sectionLabel(s.section)})</option>)}</Select></Field>
                                <Field label="Requirement"><Select value={configForm.data.requirement} onChange={e => configForm.setData('requirement', e.target.value)}>
                                    <option value="compulsory">Compulsory</option><option value="optional">Optional</option></Select></Field>
                                <Field label="Report order"><Input type="number" value={configForm.data.report_order} onChange={e => configForm.setData('report_order', e.target.value)} /></Field>
                                <label className="flex items-end gap-2 text-sm"><input type="checkbox" checked={configForm.data.is_offered} onChange={e => configForm.setData('is_offered', e.target.checked)} /> Offered</label>
                                <Field label="Max score (blank = catalogue)"><Input type="number" value={configForm.data.max_score} onChange={e => configForm.setData('max_score', e.target.value)} /></Field>
                                <Field label="Pass mark (blank = catalogue)"><Input type="number" value={configForm.data.pass_mark} onChange={e => configForm.setData('pass_mark', e.target.value)} /></Field>
                                <Field label="Scheme of work"><Input value={configForm.data.scheme_of_work} onChange={e => configForm.setData('scheme_of_work', e.target.value)} /></Field>
                                <button className="btn-primary btn-sm w-fit" disabled={configForm.processing}>Save availability</button>
                            </form>
                            <div className="mt-4 overflow-x-auto"><table className="table">
                                <thead><tr><th>Class / stream</th><th>Offered subjects (compulsory first)</th></tr></thead>
                                <tbody>{classes.flatMap(c => {
                                    const classStreams = streams.filter(s => s.class_id === c.id && s.is_active)
                                    const scopes = classStreams.length ? classStreams : [null]
                                    return scopes.map(stream => {
                                        const offered = offeredFor(c.id, stream?.id)
                                        return (
                                            <tr key={`${c.id}:${stream?.id ?? ''}`}>
                                                <td>{c.name}{stream ? ` ${stream.name}` : ''}</td>
                                                <td>{offered.length
                                                    ? offered.map(r => `${subjectName(r.subject_id)} (${r.requirement}${r.stream_id ? ', stream only' : ''})`).join(', ')
                                                    : <span className="text-amber-700">none offered</span>}</td>
                                            </tr>
                                        )
                                    })
                                })}</tbody></table></div>
                        </Section>
                        <Section title="Curriculum topics & subtopics" hint="Topics belong to a JSS or SS subject, optionally one class, with objectives, resources, sequence and term allocation.">
                            <ul className="space-y-1 text-sm text-slate-600">{curriculum.map(t => (
                                <li key={t.id} className="flex flex-wrap items-center gap-2">
                                    <span>{t.parent_id ? '↳ ' : ''}<strong>{t.title}</strong> · {subjectName(t.subject_id)}{t.class_id ? ` · ${className(t.class_id)}` : ' · all classes'} · seq {t.sequence}{t.objectives ? ` · ${t.objectives}` : ''}</span>
                                    <button className="btn-ghost btn-sm text-red-600" onClick={() => router.delete(`/admin/secondary/curriculum/${t.id}`, { preserveScroll: true })}>Delete</button>
                                </li>))}</ul>
                            <form className="mt-4 grid gap-3 sm:grid-cols-3" onSubmit={e => {
                                e.preventDefault()
                                post('/admin/secondary/curriculum', {
                                    ...topicForm.data,
                                    class_id: topicForm.data.class_id || null,
                                    parent_id: topicForm.data.parent_id || null,
                                    term_id: topicForm.data.term_id || null,
                                })
                            }}>
                                <Field label="Subject"><Select value={topicForm.data.subject_id} onChange={e => topicForm.setData('subject_id', e.target.value)}>
                                    {subjects.map(s => <option key={s.id} value={s.id}>{s.name} ({sectionLabel(s.section)})</option>)}</Select></Field>
                                <Field label="Class (blank = all)"><Select value={topicForm.data.class_id} onChange={e => topicForm.setData('class_id', e.target.value)}>
                                    <option value="">All classes</option>
                                    {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}</Select></Field>
                                <Field label="Parent topic (subtopic)"><Select value={topicForm.data.parent_id} onChange={e => topicForm.setData('parent_id', e.target.value)}>
                                    <option value="">Top-level topic</option>
                                    {curriculum.filter(t => !t.parent_id).map(t => <option key={t.id} value={t.id}>{t.title}</option>)}</Select></Field>
                                <Field label="Title"><Input value={topicForm.data.title} onChange={e => topicForm.setData('title', e.target.value)} required /></Field>
                                <Field label="Objectives"><Input value={topicForm.data.objectives} onChange={e => topicForm.setData('objectives', e.target.value)} /></Field>
                                <Field label="Sequence"><Input type="number" value={topicForm.data.sequence} onChange={e => topicForm.setData('sequence', e.target.value)} /></Field>
                                <button className="btn-primary btn-sm w-fit" disabled={topicForm.processing}>Add topic</button>
                            </form>
                        </Section>
                    </>)}

                    {tab === 'teachers' && (<>
                        <Section title="Allocate a subject teacher" hint="Eligibility (section + subject), offered-to-stream, duplicate coverage and the weekly workload cap are enforced server-side. Confirm co-teaching / cap override explicitly when intended.">
                            <form className="grid gap-3 sm:grid-cols-3" onSubmit={e => {
                                e.preventDefault()
                                post('/admin/secondary/subject-allocations', {
                                    ...allocForm.data, stream_id: allocForm.data.stream_id || null,
                                })
                            }}>
                                <Field label="Teacher"><Select value={allocForm.data.teacher_id} onChange={e => allocForm.setData('teacher_id', e.target.value)} required>
                                    <option value="">Choose active teacher…</option>
                                    {activeTeachers.map(t => <option key={t.id} value={t.id}>{t.first_name} {t.last_name} · {t.workload?.periods_per_week ?? 0} periods/week</option>)}</Select></Field>
                                <Field label="Class"><Select value={allocForm.data.class_id} onChange={e => allocForm.setData({ ...allocForm.data, class_id: e.target.value, stream_id: '' })}>
                                    {classes.filter(c => c.is_active).map(c => <option key={c.id} value={c.id}>{c.name} ({sectionLabel(c.section)})</option>)}</Select></Field>
                                <Field label="Stream (blank = whole class)"><Select value={allocForm.data.stream_id} onChange={e => allocForm.setData('stream_id', e.target.value)}>
                                    <option value="">Whole class</option>
                                    {streams.filter(s => String(s.class_id) === String(allocForm.data.class_id)).map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>
                                <Field label="Subject"><Select value={allocForm.data.subject_id} onChange={e => allocForm.setData('subject_id', e.target.value)}>
                                    {subjects.map(s => <option key={s.id} value={s.id}>{s.name} ({sectionLabel(s.section)})</option>)}</Select></Field>
                                <Field label="Periods per week"><Input type="number" value={allocForm.data.periods_per_week} onChange={e => allocForm.setData('periods_per_week', e.target.value)} /></Field>
                                <label className="flex items-end gap-2 text-sm"><input type="checkbox" checked={allocForm.data.force} onChange={e => allocForm.setData('force', e.target.checked)} /> Confirm co-teaching / exceed workload cap</label>
                                <button className="btn-primary btn-sm w-fit" disabled={allocForm.processing}>Allocate subject teacher</button>
                            </form>
                            <h4 className="mt-5 font-medium text-slate-800">Allocations & history</h4>
                            <div className="mt-2 overflow-x-auto"><table className="table">
                                <thead><tr><th>Teacher</th><th>Subject</th><th>Class / stream</th><th>Periods</th><th>State</th><th>Effective</th><th></th></tr></thead>
                                <tbody>{subjectAllocations.map(a => (
                                    <tr key={a.id} className={a.is_active ? '' : 'opacity-50'}>
                                        <td>{a.teacher ? `${a.teacher.first_name} ${a.teacher.last_name}` : teacherName(a.teacher_id)}</td>
                                        <td>{a.subject?.name ?? subjectName(a.subject_id)}</td>
                                        <td>{a.school_class?.name ?? className(a.class_id)}{a.stream ? ` ${a.stream.name}` : ''}</td>
                                        <td>{a.periods_per_week ?? '—'}</td>
                                        <td><span className="badge-gray">{a.is_active ? 'active' : 'ended'}</span></td>
                                        <td>{a.effective_from ? String(a.effective_from).slice(0, 10) : ''}{a.effective_to ? ` → ${String(a.effective_to).slice(0, 10)}` : ''}{a.ended_reason ? ` · ${a.ended_reason}` : ''}</td>
                                        <td>{a.is_active && (
                                            <button className="btn-ghost btn-sm text-red-600"
                                                onClick={() => post(`/admin/secondary/subject-allocations/${a.id}/end`, { reason: 'Ended from Secondary hub' })}>End</button>
                                        )}</td>
                                    </tr>
                                ))}</tbody></table></div>
                        </Section>
                        <Section title="Teachers: eligibility, workload & lifecycle" hint="Eligibility is Junior, Senior or both, plus approved subjects. Deactivation blocks login and vacates live duties only after confirmation; history is preserved.">
                            <div className="space-y-4">{teachers.map(t => {
                                const state = eligibility[t.id] ?? {
                                    junior: (t.eligibility ?? []).includes('junior'),
                                    senior: (t.eligibility ?? []).includes('senior'),
                                    subjects: t.subject_eligibility ?? [],
                                }
                                const setState = next => setEligibility({ ...eligibility, [t.id]: next })
                                return (
                                    <div key={t.id} className="rounded-lg border border-slate-200 p-4 text-sm">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <strong>{t.first_name} {t.last_name}</strong>
                                            <span className="badge-gray">{t.status}</span>
                                            <span className="text-slate-500">
                                                {t.workload?.subject_allocations ?? 0} subject allocation(s) · {t.workload?.periods_per_week ?? 0}/{rules.max_periods_per_week ?? 30} periods/week
                                                {' · '}{t.workload?.class_teacher_streams ?? 0} class-teacher stream(s)
                                            </span>
                                            <Select value="" onChange={e => {
                                                if (!e.target.value) return
                                                const force = (t.warnings ?? []).length > 0
                                                    && window.confirm(`Live duties:\n${t.warnings.join('\n')}\n\nVacate them and change status? History is preserved.`)
                                                if ((t.warnings ?? []).length && !force) return
                                                post(`/admin/secondary/teachers/${t.id}/status`, { status: e.target.value, force })
                                            }}>
                                                <option value="">Status…</option>
                                                {TEACHER_STATUSES.map(st => <option key={st} value={st}>{st}</option>)}
                                            </Select>
                                        </div>
                                        {!!(t.warnings ?? []).length && (
                                            <p className="mt-1 text-xs text-amber-700">{t.warnings.join(' · ')}</p>
                                        )}
                                        <div className="mt-3 flex flex-wrap items-center gap-3">
                                            <label className="flex items-center gap-1"><input type="checkbox" checked={state.junior}
                                                onChange={e => setState({ ...state, junior: e.target.checked })} /> Junior (JSS)</label>
                                            <label className="flex items-center gap-1"><input type="checkbox" checked={state.senior}
                                                onChange={e => setState({ ...state, senior: e.target.checked })} /> Senior (SS)</label>
                                            <Select multiple size={4} value={state.subjects.map(String)}
                                                onChange={e => setState({ ...state, subjects: [...e.target.selectedOptions].map(o => Number(o.value)) })}>
                                                {subjects.map(s => <option key={s.id} value={s.id}>{s.name} ({sectionLabel(s.section)})</option>)}
                                            </Select>
                                            <button className="btn-secondary btn-sm"
                                                onClick={() => post(`/admin/secondary/teachers/${t.id}/eligibility`, {
                                                    sections: [state.junior && 'junior', state.senior && 'senior'].filter(Boolean),
                                                    subject_ids: state.subjects,
                                                })}>
                                                Save eligibility
                                            </button>
                                        </div>
                                    </div>
                                )
                            })}</div>
                        </Section>
                    </>)}


                    {tab === 'assessment' && (<>
                        <Section title="Assessment components & weighting"
                            hint={`Active components must total ${settings.assessment_total ?? 100}. CA/test/assignment/practical count toward CA; exam is the examination component. With no components configured, teachers keep plain CA + exam entry.`}>
                            {assessmentComponents.length ? (
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[560px] text-sm">
                                        <thead><tr className="text-left text-xs text-slate-500">
                                            <th className="py-2 pr-3">Component</th><th className="py-2 pr-3">Kind</th>
                                            <th className="py-2 pr-3">Maximum / weight</th><th className="py-2 pr-3">Active</th><th className="py-2"></th>
                                        </tr></thead>
                                        <tbody>
                                            {assessmentComponents.map(c => (
                                                <tr key={c.id} className="border-t border-slate-100">
                                                    <td className="py-2 pr-3"><strong>{c.name}</strong> <span className="text-xs text-slate-500">{c.code}</span></td>
                                                    <td className="py-2 pr-3">{c.kind}</td>
                                                    <td className="py-2 pr-3">{c.max_score}</td>
                                                    <td className="py-2 pr-3">{c.is_active ? 'yes' : 'no'}</td>
                                                    <td className="py-2">
                                                        {c.is_active && <button className="btn-secondary btn-sm"
                                                            onClick={() => router.delete(`/admin/secondary/assessment-components/${c.id}`, { preserveScroll: true })}>
                                                            Deactivate</button>}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            ) : (
                                <button className="btn-primary btn-sm"
                                    onClick={() => post('/admin/secondary/assessment-components/defaults')}>
                                    Set up defaults (CA 10 · Test 10 · Assignment 10 · Practical 10 · Exam 60)
                                </button>
                            )}
                            <form className="mt-4 grid gap-3 sm:grid-cols-3" onSubmit={e => {
                                e.preventDefault()
                                componentForm.post('/admin/secondary/assessment-components', { preserveScroll: true })
                            }}>
                                <Field label="Name"><Input required value={componentForm.data.name}
                                    onChange={e => componentForm.setData('name', e.target.value)} /></Field>
                                <Field label="Code"><Input required value={componentForm.data.code}
                                    onChange={e => componentForm.setData('code', e.target.value)} /></Field>
                                <Field label="Kind">
                                    <Select value={componentForm.data.kind}
                                        onChange={e => componentForm.setData('kind', e.target.value)}>
                                        {['ca', 'test', 'assignment', 'practical', 'exam', 'other'].map(k =>
                                            <option key={k} value={k}>{k}</option>)}
                                    </Select>
                                </Field>
                                <Field label="Maximum / weight"><Input type="number" step="0.5" min="0" required
                                    value={componentForm.data.max_score}
                                    onChange={e => componentForm.setData('max_score', e.target.value)} /></Field>
                                <Field label="Sequence"><Input type="number" min="1" value={componentForm.data.sequence}
                                    onChange={e => componentForm.setData('sequence', e.target.value)} /></Field>
                                <button className="btn-primary btn-sm w-fit self-end" disabled={componentForm.processing}>Save component</button>
                            </form>
                        </Section>

                        <Section title="Result lifecycle review"
                            hint="Draft → submitted → under review → approved → published → locked. Return and reopen need a reason and are audited with previous/new status.">
                            {resultSubmissions.length ? (
                                <div className="space-y-3">
                                    {resultSubmissions.map(sub => (
                                        <div key={sub.id} className="rounded-lg border border-slate-200 px-3 py-3 text-sm">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <strong>{sub.class_name} {sub.stream_name ?? ''} — {sub.subject_name}</strong>
                                                <span className="badge-gray">{sub.status.replace('_', ' ')}</span>
                                                <span className="text-slate-500">{sub.exam_session} · {sub.teacher ?? ''}</span>
                                            </div>
                                            {sub.return_reason && <p className="mt-1 text-red-700">Reason: {sub.return_reason}</p>}
                                            {!!sub.events?.length && (
                                                <p className="mt-1 text-xs text-slate-500">
                                                    {sub.events.map(e => `${e.previous_status ?? '—'} → ${e.new_status}`).join(' · ')}
                                                </p>
                                            )}
                                            <div className="mt-2 flex flex-wrap items-center gap-2">
                                                <Input aria-label="Reason for return or reopen" placeholder="Reason (return / reopen)"
                                                    value={lifecycleReason[sub.id] ?? ''}
                                                    onChange={e => setLifecycleReason({ ...lifecycleReason, [sub.id]: e.target.value })} />
                                                {sub.status === 'submitted' && <button className="btn-secondary btn-sm"
                                                    onClick={() => post(`/admin/secondary/submissions/${sub.id}/under-review`)}>Under review</button>}
                                                {['submitted', 'under_review'].includes(sub.status) && <>
                                                    <button className="btn-primary btn-sm"
                                                        onClick={() => post(`/admin/secondary/submissions/${sub.id}/approve`)}>Approve</button>
                                                    <button className="btn-secondary btn-sm"
                                                        onClick={() => post(`/admin/secondary/submissions/${sub.id}/return`, { reason: lifecycleReason[sub.id] ?? '' })}>Return</button>
                                                </>}
                                                {sub.status === 'approved' && <button className="btn-primary btn-sm"
                                                    onClick={() => post(`/admin/secondary/submissions/${sub.id}/publish`)}>Publish</button>}
                                                {['approved', 'published'].includes(sub.status) && <button className="btn-secondary btn-sm"
                                                    onClick={() => post(`/admin/secondary/submissions/${sub.id}/lock`)}>Lock</button>}
                                                {['approved', 'published', 'locked'].includes(sub.status) && <button className="btn-secondary btn-sm"
                                                    onClick={() => post(`/admin/secondary/submissions/${sub.id}/reopen`, { reason: lifecycleReason[sub.id] ?? '' })}>Reopen</button>}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            ) : <p className="text-sm text-slate-500">No result submissions yet.</p>}
                        </Section>

                        <Section title="Report cards & PINs"
                            hint="Generate a whole class at once (locked/published cards are left untouched). PINs are hashed at rest, rate-limited, and shown once when generated or regenerated.">
                            {examSessions.length ? (
                                <div className="space-y-3">
                                    {examSessions.map(e => (
                                        <div key={e.id} className="rounded-lg border border-slate-200 px-3 py-3 text-sm">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <strong>{e.class_name} — {e.name}</strong>
                                                {e.is_published && <span className="badge-green">published</span>}
                                                <span className="text-slate-500">
                                                    Cards: {Object.entries(e.report_cards ?? {}).map(([k, v]) => `${k} ${v}`).join(', ') || 'none'}
                                                    {' · '}PINs: {e.pins.active} active, {e.pins.revoked} revoked, {e.pins.expired} expired
                                                </span>
                                            </div>
                                            <div className="mt-2 flex flex-wrap gap-2">
                                                <button className="btn-primary btn-sm"
                                                    onClick={() => post('/admin/secondary/report-cards/generate-class', { exam_session_id: e.id })}>
                                                    Generate class report cards</button>
                                                <button className="btn-secondary btn-sm"
                                                    onClick={() => post('/admin/secondary/pins/generate', { exam_session_id: e.id })}>
                                                    Generate PINs (published cards)</button>
                                                <Link className="btn-secondary btn-sm" href="/admin/report-cards">Open report cards</Link>
                                                <Link className="btn-secondary btn-sm" href="/admin/pins">Open PINs</Link>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            ) : <p className="text-sm text-slate-500">No exam sessions yet. Create one under Results.</p>}
                            {!!reportPins.length && (
                                <div className="mt-4 overflow-x-auto">
                                    <table className="w-full min-w-[640px] text-sm">
                                        <thead><tr className="text-left text-xs text-slate-500">
                                            <th className="py-2 pr-3">Student</th><th className="py-2 pr-3">Session</th>
                                            <th className="py-2 pr-3">PIN status</th><th className="py-2 pr-3">Uses</th><th className="py-2"></th>
                                        </tr></thead>
                                        <tbody>
                                            {reportPins.map(pin => (
                                                <tr key={pin.id} className="border-t border-slate-100">
                                                    <td className="py-2 pr-3">{pin.student} <span className="text-xs text-slate-500">{pin.admission_number}</span></td>
                                                    <td className="py-2 pr-3">{pin.exam_session}</td>
                                                    <td className="py-2 pr-3">{pin.status}{pin.expires_at ? ` · expires ${String(pin.expires_at).slice(0, 10)}` : ''}</td>
                                                    <td className="py-2 pr-3">{pin.use_count ?? 0}</td>
                                                    <td className="py-2">
                                                        <span className="flex flex-wrap gap-2">
                                                            {pin.status === 'active' && <button className="btn-secondary btn-sm"
                                                                onClick={() => post(`/admin/secondary/pins/${pin.id}/revoke`)}>Revoke</button>}
                                                            <button className="btn-secondary btn-sm"
                                                                onClick={() => post(`/admin/secondary/pins/${pin.id}/regenerate`)}>Regenerate</button>
                                                        </span>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </Section>
                    </>)}

                    {tab === 'progression' && (<>
                        <Section title="Progression JSS1 → SS3"
                            hint={`Preview first, then confirm the batch. Rules: average ≥ ${progressionRules.min_average ?? 40}% and ≥ ${progressionRules.min_subjects_passed ?? 5} subjects passed promotes; ≥ ${progressionRules.conditional_min_average ?? 35}% is conditional; below that the student is retained (repeats the class). SS3 students graduate. Choose the destination class (arm/inclination) — subjects are inherited from it, including SS1 General → SS2 Science/Arts/Commercial. Nothing applies until you confirm, and a refused batch applies nothing.`}>
                            <div className="flex flex-wrap items-end gap-3">
                                <Field label="Class"><Select value={progClass} onChange={e => { setProgClass(e.target.value); setProgStream(''); setProgPreview(null) }}>
                                    <option value="">Choose class…</option>
                                    {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                                </Select></Field>
                                <Field label="Stream (optional)"><Select value={progStream} onChange={e => setProgStream(e.target.value)}>
                                    <option value="">Whole class</option>
                                    {streams.filter(st => String(st.class_id) === String(progClass)).map(st =>
                                        <option key={st.id} value={st.id}>{st.name}</option>)}
                                </Select></Field>
                                <button className="btn-primary btn-sm" disabled={!progClass} onClick={loadPreview}>Preview progression</button>
                            </div>
                            {progError && <p className="mt-3 text-sm text-red-700">{progError}</p>}
                            {progPreview && (<div className="mt-4 space-y-3">
                                <p className="text-sm text-slate-600">
                                    {progPreview.class.name}{progPreview.next_class ? ` → ${progPreview.next_class.name}` : ' (final class)'}
                                    {' · '}{progPreview.from_session?.name ?? 'no current session'}
                                    {progPreview.to_session ? ` → ${progPreview.to_session.name}` : ' · create the next session before confirming'}
                                    {progPreview.exam_session ? ` · evidence: ${progPreview.exam_session.name}` : ' · no exam session yet'}
                                </p>
                                {progPreview.rows.length === 0 && <p className="text-sm text-slate-500">No active students in this class/stream.</p>}
                                {progPreview.rows.map(row => {
                                    const d = progDecisions[row.student_id] ?? { decision: row.recommendation }
                                    const pathway = progPreview.pathway_required && ['promoted', 'conditional', 'exceptional'].includes(d.decision)
                                    const pathwayStream = progPreview.next_streams.find(st => String(st.id) === String(d.to_stream_id))
                                    return (
                                        <div key={row.student_id} className="rounded-xl border border-slate-200 px-4 py-3">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <p className="font-medium text-slate-800">{row.student}
                                                    <span className="ml-2 text-xs text-slate-500">{row.admission_number}{row.stream_id ? ` · ${streamName(row.stream_id)}` : ''}</span></p>
                                                <span className="text-sm text-slate-600">
                                                    {row.average !== null ? `${row.average}% · ${row.subjects_passed}/${row.subjects_scored} passed` : 'no scores'}
                                                    {row.class_teacher_decision ? ` · class teacher: ${row.class_teacher_decision}` : ''}
                                                </span>
                                            </div>
                                            {row.warnings.map(w => <p key={w} className="mt-1 text-xs text-amber-700">{w}</p>)}
                                            <div className="mt-2 flex flex-wrap gap-3">
                                                <Field label="Decision"><Select value={d.decision}
                                                    onChange={e => setDecision(row.student_id, { decision: e.target.value })}>
                                                    {['promoted', 'conditional', 'retained', 'exceptional', 'transferred', 'withdrawn', 'graduated']
                                                        .map(v => <option key={v} value={v}>{v}{v === row.recommendation ? ' (recommended)' : ''}</option>)}
                                                </Select></Field>
                                                {['promoted', 'conditional', 'exceptional', 'retained'].includes(d.decision) && progPreview.next_streams.length > 0 && (
                                                    <Field label={pathway ? 'SS1 class (required)' : 'Destination class'}>
                                                        <Select value={d.to_stream_id ?? ''} onChange={e => setDecision(row.student_id, { to_stream_id: e.target.value })}>
                                                            <option value="">{d.decision === 'retained' ? 'Same class' : 'Choose class…'}</option>
                                                            {progPreview.next_streams.map(st => <option key={st.id} value={st.id}>{st.name}{st.inclination ? ` · ${st.inclination}` : ''}{st.arm ? ` · arm ${st.arm}` : ''}</option>)}
                                                        </Select></Field>
                                                )}
                                                {d.decision === 'exceptional' && (
                                                    <Field label="Destination class"><Select value={d.to_class_id ?? ''}
                                                        onChange={e => setDecision(row.student_id, { to_class_id: e.target.value })}>
                                                        <option value="">Next class</option>
                                                        {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                                                    </Select></Field>
                                                )}
                                                {['exceptional', 'transferred', 'withdrawn'].includes(d.decision) && (
                                                    <Field label="Reason (required)"><Input value={d.reason ?? ''}
                                                        onChange={e => setDecision(row.student_id, { reason: e.target.value })} /></Field>
                                                )}
                                            </div>
                                            {pathwayStream && ['promoted', 'conditional', 'exceptional'].includes(d.decision) && (
                                                <p className="mt-2 text-xs text-slate-600">
                                                    Inherited {progPreview.next_class?.name} {pathwayStream.name} curriculum
                                                    {pathwayStream.inclination ? ` (${pathwayStream.inclination})` : ''}:{' '}
                                                    {(pathwayStream.curriculum_subjects ?? []).map(sub =>
                                                        `${sub.name}${sub.requirement === 'compulsory' ? ' *' : ''}`).join(', ')
                                                        || 'not configured yet'}
                                                </p>
                                            )}
                                        </div>
                                    )
                                })}
                                {progPreview.rows.length > 0 && (
                                    <button className="btn-primary btn-sm" onClick={() => {
                                        if (!window.confirm(`Apply progression for ${progPreview.rows.length} student(s)? History is preserved and this cannot be applied twice.`)) return
                                        router.post(`/admin/secondary/classes/${progPreview.class.id}/progression`,
                                            { decisions: progDecisions }, { preserveScroll: true, onSuccess: () => setProgPreview(null) })
                                    }}>Confirm batch</button>
                                )}
                            </div>)}
                        </Section>
                        <Section title="Progression history" hint="Newest first, paginated. Every batch keeps its from/to class, stream, years and reason.">
                            <ul className="space-y-1.5 text-sm text-slate-600">
                                {(progressionHistory?.data ?? []).map(h => (
                                    <li key={h.id}>{h.student} ({h.admission_number}) · {h.status} · {h.from_class ?? '—'}
                                        {h.to_class ? ` → ${h.to_class}${h.to_stream ? ` ${h.to_stream}` : ''}` : ''}
                                        {' · '}{h.from_year}→{h.to_year}{h.remarks ? ` · ${h.remarks}` : ''}</li>
                                ))}
                                {!(progressionHistory?.data ?? []).length && <li>No progression has been applied yet.</li>}
                            </ul>
                            {progressionHistory?.total > (progressionHistory?.per_page ?? 25) &&
                                <p className="mt-2 text-xs text-slate-500">Showing {progressionHistory.data.length} of {progressionHistory.total}. Use the progression-history endpoint for more pages.</p>}
                        </Section>
                        <Section title="Announcements" hint="Audience-scoped: admin, teachers or students, optionally one class/stream. Students only ever see student/all notices for their own class/stream. There is no parent audience.">
                            <form className="grid gap-3 sm:grid-cols-3" onSubmit={e => { e.preventDefault(); announcementForm.post('/admin/secondary/announcements', { preserveScroll: true, onSuccess: () => announcementForm.reset() }) }}>
                                <Field label="Title"><Input required value={announcementForm.data.title} onChange={e => announcementForm.setData('title', e.target.value)} /></Field>
                                <Field label="Audience"><Select value={announcementForm.data.audience} onChange={e => announcementForm.setData('audience', e.target.value)}>
                                    <option value="students">Students</option><option value="teachers">Teachers</option>
                                    <option value="admin">Admin only</option><option value="all">Everyone in Secondary</option>
                                </Select></Field>
                                <Field label="Status"><Select value={announcementForm.data.status} onChange={e => announcementForm.setData('status', e.target.value)}>
                                    <option value="published">Published</option><option value="draft">Draft</option>
                                    <option value="scheduled">Scheduled</option><option value="archived">Archived</option>
                                </Select></Field>
                                <Field label="Target class (optional)"><Select value={announcementForm.data.target_class_id}
                                    onChange={e => announcementForm.setData({ ...announcementForm.data, target_class_id: e.target.value, target_stream_id: '' })}>
                                    <option value="">All classes</option>
                                    {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                                </Select></Field>
                                <Field label="Target stream (optional)"><Select value={announcementForm.data.target_stream_id}
                                    onChange={e => announcementForm.setData('target_stream_id', e.target.value)}>
                                    <option value="">All streams</option>
                                    {streams.filter(st => String(st.class_id) === String(announcementForm.data.target_class_id))
                                        .map(st => <option key={st.id} value={st.id}>{st.name}</option>)}
                                </Select></Field>
                                <Field label="Message"><Input required value={announcementForm.data.body} onChange={e => announcementForm.setData('body', e.target.value)} /></Field>
                                <button className="btn-primary btn-sm w-fit" disabled={announcementForm.processing}>Save announcement</button>
                            </form>
                            <ul className="mt-4 space-y-2 text-sm">
                                {announcements.map(a => (
                                    <li key={a.id} className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-100 px-3 py-2">
                                        <span><strong>{a.title}</strong> <span className="text-slate-500">· {a.audience} · {a.status}
                                            {a.target_class_id ? ` · ${className(a.target_class_id)}${a.target_stream_id ? ` ${streamName(a.target_stream_id)}` : ''}` : ''}</span></span>
                                        <button className="btn-secondary btn-sm" onClick={() =>
                                            router.delete(`/admin/secondary/announcements/${a.id}`, { preserveScroll: true })}>Delete</button>
                                    </li>
                                ))}
                                {!announcements.length && <li className="text-slate-500">No announcements yet.</li>}
                            </ul>
                        </Section>
                    </>)}

                    {tab === 'reports' && (<>
                        <Section title="Reports (CSV, opens in Excel)">
                            <div className="flex flex-wrap gap-2">
                                {[['students', 'Students'], ['classes', 'Classes'], ['teachers', 'Teachers & workload'],
                                    ['allocations', 'Subject allocations & history'], ['curricula', 'Class curricula']]
                                    .map(([type, label]) => (
                                        <a key={type} className="btn-secondary btn-sm" href={`/admin/secondary/report?type=${type}`}>{label}</a>
                                    ))}
                            </div>
                        </Section>
                        <Section title="Secondary settings" hint="Admission format tokens: {YYYY} {YY} {SEQ} {SEQ:3}. Blank uses SEC/{YYYY}/{SEQ:3}.">
                            <form className="grid gap-3 sm:grid-cols-3" onSubmit={e => {
                                e.preventDefault()
                                post('/admin/secondary/settings', {
                                    ...settingsForm.data,
                                    secondary_inclinations: settingsForm.data.secondary_inclinations_text
                                        .split(',').map(v => v.trim()).filter(Boolean),
                                })
                            }}>
                                <Field label="Inclinations (comma-separated, custom names allowed)"><Input value={settingsForm.data.secondary_inclinations_text} onChange={e => settingsForm.setData('secondary_inclinations_text', e.target.value)} placeholder="Science, Arts, Commercial, General" /></Field>
                                <Field label="Admission number format"><Input value={settingsForm.data.admission_number_format} onChange={e => settingsForm.setData('admission_number_format', e.target.value)} placeholder="SEC/{YYYY}/{SEQ:3}" /></Field>
                                <Field label="Minimum subjects per class curriculum"><Input type="number" value={settingsForm.data.secondary_min_subjects} onChange={e => settingsForm.setData('secondary_min_subjects', e.target.value)} /></Field>
                                <Field label="Maximum subjects per class curriculum"><Input type="number" value={settingsForm.data.secondary_max_subjects} onChange={e => settingsForm.setData('secondary_max_subjects', e.target.value)} /></Field>
                                <Field label="Max teaching periods / week"><Input type="number" value={settingsForm.data.secondary_max_periods_per_week} onChange={e => settingsForm.setData('secondary_max_periods_per_week', e.target.value)} /></Field>
                                <Field label="Assessment total (components must sum to this)"><Input type="number" value={settingsForm.data.assessment_total} onChange={e => settingsForm.setData('assessment_total', e.target.value)} /></Field>
                                <Field label="Position scope">
                                    <Select value={settingsForm.data.position_scope} onChange={e => settingsForm.setData('position_scope', e.target.value)}>
                                        <option value="combined">Combined (whole class)</option>
                                        <option value="stream">Stream / arm</option>
                                    </Select>
                                </Field>
                                <label className="flex items-center gap-2 text-sm text-slate-700">
                                    <input type="checkbox" checked={!!settingsForm.data.secondary_subject_period_attendance}
                                        onChange={e => settingsForm.setData('secondary_subject_period_attendance', e.target.checked)} />
                                    Subject teachers may take subject-period attendance
                                </label>
                                <Field label="Promotion minimum average %"><Input type="number" value={settingsForm.data.secondary_promotion_min_average} onChange={e => settingsForm.setData('secondary_promotion_min_average', e.target.value)} /></Field>
                                <Field label="Conditional promotion minimum average %"><Input type="number" value={settingsForm.data.secondary_promotion_conditional_min_average} onChange={e => settingsForm.setData('secondary_promotion_conditional_min_average', e.target.value)} /></Field>
                                <Field label="Promotion minimum subjects passed"><Input type="number" value={settingsForm.data.secondary_promotion_min_subjects_passed} onChange={e => settingsForm.setData('secondary_promotion_min_subjects_passed', e.target.value)} /></Field>
                                <label className="flex items-center gap-2 text-sm text-slate-700">
                                    <input type="checkbox" checked={!!settingsForm.data.secondary_promotion_require_compulsory_pass}
                                        onChange={e => settingsForm.setData('secondary_promotion_require_compulsory_pass', e.target.checked)} />
                                    Promotion requires passing every compulsory subject
                                </label>
                                <button className="btn-primary btn-sm w-fit" disabled={settingsForm.processing}>Save settings</button>
                            </form>
                        </Section>
                        <Section title="Audit log" hint="Append-only: actor, role, action, record, previous/new values.">
                            <ul className="space-y-1 text-sm text-slate-600">{auditLogs.map(log => (
                                <li key={log.id}>{String(log.created_at).slice(0, 16).replace('T', ' ')} · {log.action}
                                    {log.entity_type ? ` · ${log.entity_type} #${log.entity_id ?? ''}` : ''}
                                    {log.actor_role ? ` · ${log.actor_role}` : ''}</li>
                            ))}</ul>
                        </Section>
                    </>)}
                </div>
            </AdminLayout>
        </>
    )
}
