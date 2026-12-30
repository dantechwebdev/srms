import { Head, Link, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../../components/layout/AdminLayout'
import { Field, Input, Select } from '../../../components/ui'

const today = () => new Date().toISOString().slice(0, 10)
const post = (url, data = {}) => router.post(url, data, { preserveScroll: true })

function Section({ title, hint, children }) {
    return (
        <section className="panel px-4 py-5 sm:px-5">
            <h3 className="panel-title">{title}</h3>
            {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
            <div className="mt-4">{children}</div>
        </section>
    )
}

function Avatar({ name, photo }) {
    return photo
        ? <img src={photo} alt="" className="h-11 w-11 shrink-0 rounded-full object-cover" />
        : <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-sm font-bold text-white" style={{ background: 'var(--ink-800)' }}>
            {(name ?? '?').split(' ').map(w => w[0]).slice(0, 2).join('')}</span>
}

const statusBadge = (s) => ({
    draft: 'badge-gray', submitted: 'badge-blue', under_review: 'badge-blue',
    approved: 'badge-green', published: 'badge-green', locked: 'badge-green',
    returned: 'badge-red', not_started: 'badge-gray',
}[s] ?? 'badge-gray')

export default function SecondaryWorkspace(props) {
    const { dashboard, subject_allocations = [], class_scopes = [], lessons, urls } = props
    const [tab, setTab] = useState('dashboard')
    const [allocationKey, setAllocationKey] = useState(subject_allocations[0]?.key ?? '')
    const allocation = subject_allocations.find(a => a.key === allocationKey) ?? subject_allocations[0]
    const [scopeKey, setScopeKey] = useState(
        class_scopes[0] ? `${class_scopes[0].class_id}:${class_scopes[0].stream_id ?? ''}` : '')
    const scope = class_scopes.find(s => `${s.class_id}:${s.stream_id ?? ''}` === scopeKey) ?? class_scopes[0]

    const [periodLabel, setPeriodLabel] = useState('Period 1')
    const [periodDate, setPeriodDate] = useState(today())
    const [periodEntries, setPeriodEntries] = useState({})
    const lessonForm = useForm({
        class_id: '', stream_id: '', subject_id: '', curriculum_topic_id: '',
        topic: '', objectives: '', materials: '', activities: '',
        planned_on: today(), notes: '', completion_status: 'planned',
    })
    const [remarks, setRemarks] = useState({})
    const [promotion, setPromotion] = useState({})
    const [classComment, setClassComment] = useState('')

    const tabs = [['dashboard', 'Dashboard'], ['subject', 'Subject Teacher'],
        ['class', 'Class Teacher'], ['lessons', 'Lesson Plans'],
        ['news', 'Announcements & Calendar']]

    const submitPeriod = () => {
        if (!allocation) return
        const entries = {}
        allocation.roster.forEach(s => {
            entries[s.id] = { status: periodEntries[s.id] ?? 'present', remarks: '' }
        })
        post('/teacher/secondary/period-attendance', {
            class_id: allocation.class_id, stream_id: allocation.stream_id ?? '',
            subject_id: allocation.subject_id, period_label: periodLabel,
            date: periodDate, entries,
        })
    }

    const submitRemarks = (submit) => {
        if (!scope?.exam) return
        post('/teacher/secondary/remarks', {
            exam_session_id: scope.exam.id, class_id: scope.class_id,
            stream_id: scope.stream_id ?? '',
            class_teacher_comment: classComment || scope.preparation?.class_teacher_comment || '',
            remarks, promotion, submit,
        })
    }

    return (
        <>
            <Head title="Secondary Teacher Workspace" />
            <AdminLayout title="Secondary Teacher Workspace">
                <div className="space-y-5">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-3">
                            <Avatar name={dashboard.teacher.full_name} photo={dashboard.teacher.photo_url} />
                            <div>
                                <p className="eyebrow">Secondary Teacher Workspace</p>
                                <h2 className="text-[22px] font-semibold text-slate-900">{dashboard.teacher.full_name}</h2>
                                <p className="text-[13px] text-slate-500">
                                    {[dashboard.teacher.employee_number, dashboard.session?.name, dashboard.term?.name].filter(Boolean).join(' · ') || 'No current session/term set'}
                                </p>
                            </div>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Link className="btn-secondary btn-sm min-h-11" href={urls.attendance}>Daily register</Link>
                            <Link className="btn-secondary btn-sm min-h-11" href={urls.results}>Results entry</Link>
                            <Link className="btn-secondary btn-sm min-h-11" href={urls.timetable}>My timetable</Link>
                        </div>
                    </div>

                    <div className="flex flex-wrap gap-2" role="tablist">
                        {tabs.map(([key, label]) => (
                            <button key={key} role="tab" aria-selected={tab === key} onClick={() => setTab(key)}
                                className={`${tab === key ? 'btn-primary' : 'btn-secondary'} btn-sm min-h-11`}>{label}</button>
                        ))}
                    </div>

                    {tab === 'dashboard' && (
                        <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                            <Section title="Subject-teacher allocations"
                                hint="Only subjects/classes/streams allocated to you. Assessment entry and period attendance belong to this scope.">
                                {subject_allocations.length ? subject_allocations.map(a => (
                                    <div key={a.key} className="mb-2 rounded-lg border border-slate-200 px-3 py-3 text-sm">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span><strong>{a.label}</strong> · {a.roster_count} student(s)
                                                {a.periods_per_week ? ` · ${a.periods_per_week} period(s)/week` : ''}</span>
                                            {a.assessment && <span className={statusBadge(a.assessment.submission_status)}>{a.assessment.submission_status.replace('_', ' ')}</span>}
                                        </div>
                                        <p className="mt-1 text-slate-600">
                                            Curriculum coverage {a.curriculum.coverage.percent ?? '—'}%
                                            {a.performance ? ` · average ${a.performance.average_pct ?? '—'}% · ${a.performance.passed ?? 0} passed / ${a.performance.failed ?? 0} failed` : ''}
                                            {a.assessment?.progress ? ` · marks ${a.assessment.progress.entered}/${a.assessment.progress.expected}` : ''}
                                        </p>
                                    </div>
                                )) : <p className="text-sm text-slate-500">No subject allocations yet. Ask your Secondary administrator to allocate subjects to you.</p>}
                            </Section>
                            <Section title="Class-teacher streams"
                                hint="Roster, daily attendance, remarks and promotion for your stream. This scope does not grant subject result entry.">
                                {class_scopes.length ? class_scopes.map(s => (
                                    <div key={`${s.class_id}:${s.stream_id ?? ''}`} className="mb-2 rounded-lg border border-slate-200 px-3 py-3 text-sm">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span><strong>{s.label}</strong> · {s.roster_count} student(s)</span>
                                            {s.attendance_today.marked
                                                ? <span className="badge-green">Register marked</span>
                                                : <Link className="btn-primary btn-sm min-h-11"
                                                    href={`${urls.attendance}?class_id=${s.class_id}${s.stream_id ? `&stream_id=${s.stream_id}` : ''}&date=${today()}`}>Mark attendance</Link>}
                                        </div>
                                        <p className="mt-1 text-slate-600">Today: {s.attendance_today.present} present · {s.attendance_today.absent} absent · {s.attendance_today.late} late · {s.attendance_today.excused} excused
                                            {s.attention.length ? ` · ${s.attention.length} student(s) need attention` : ''}</p>
                                    </div>
                                )) : <p className="text-sm text-slate-500">You are not a class teacher of a Secondary stream.</p>}
                            </Section>
                            <Section title="This week's lessons">
                                {dashboard.lessons_this_week.length
                                    ? <ul className="space-y-1 text-sm">{dashboard.lessons_this_week.map(l => (
                                        <li key={l.id}>{l.planned_on} — {l.subject ? `${l.subject}: ` : ''}{l.topic} <span className="badge-gray">{l.completion_status}</span></li>))}</ul>
                                    : <p className="text-sm text-slate-500">No lessons planned this week.</p>}
                            </Section>
                            <Section title="Announcements & calendar">
                                <AnnouncementList dashboard={dashboard} />
                            </Section>
                        </div>
                    )}

                    {tab === 'subject' && (
                        <div className="space-y-5">
                            {!allocation && <div className="card p-5 text-sm text-slate-600">No subject allocations yet.</div>}
                            {allocation && (<>
                                <div className="flex flex-wrap items-center gap-3">
                                    <Select aria-label="Subject allocation" value={allocation.key}
                                        onChange={e => { setAllocationKey(e.target.value); setPeriodEntries({}) }}>
                                        {subject_allocations.map(a => <option key={a.key} value={a.key}>{a.label}</option>)}
                                    </Select>
                                    <span className="text-sm text-slate-600">
                                        {allocation.requirement ?? ''} · max {allocation.max_score} · pass {allocation.pass_mark}
                                    </span>
                                    {allocation.assessment && (
                                        <Link className="btn-primary btn-sm min-h-11" href={allocation.assessment.entry_url}>
                                            Enter marks ({allocation.assessment.exam_session_name})
                                        </Link>
                                    )}
                                </div>
                                <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                                    <Section title="Class roster" hint="Every student in this class — subjects are inherited from the class curriculum.">
                                        <ul className="divide-y divide-slate-100">
                                            {allocation.roster.map(s => (
                                                <li key={s.id} className="flex items-center gap-3 py-2 text-sm">
                                                    <Avatar name={s.full_name} photo={s.photo_url} />
                                                    <span className="min-w-0 flex-1">
                                                        <Link className="font-medium text-slate-900 underline" href={s.profile_url}>{s.full_name}</Link>
                                                        <span className="block text-xs text-slate-500">{s.admission_number}</span>
                                                    </span>
                                                </li>
                                            ))}
                                        </ul>
                                        {!allocation.roster.length && <p className="text-sm text-slate-500">No students in this class yet.</p>}
                                    </Section>
                                    <Section title="Assessment & performance">
                                        {allocation.assessment ? (
                                            <div className="space-y-2 text-sm">
                                                <p>{allocation.assessment.exam_session_name} — <span className={statusBadge(allocation.assessment.submission_status)}>{allocation.assessment.submission_status.replace('_', ' ')}</span>
                                                    {allocation.assessment.is_published ? ' · session published' : ''}</p>
                                                <p>Marks entered {allocation.assessment.progress.entered}/{allocation.assessment.progress.expected}
                                                    {' '}· missing {allocation.assessment.progress.missing}
                                                    {' '}· average {allocation.assessment.progress.average_pct ?? '—'}%
                                                    {' '}· passed {allocation.assessment.progress.passed ?? 0} / failed {allocation.assessment.progress.failed ?? 0}</p>
                                                {allocation.assessment.return_reason && (
                                                    <p className="rounded-lg bg-red-50 px-3 py-2 text-red-800">Returned: {allocation.assessment.return_reason}</p>
                                                )}
                                                {!!allocation.assessment.progress.missing_students?.length && (
                                                    <p className="text-amber-700">Missing: {allocation.assessment.progress.missing_students.map(s => s.name).join(', ')}</p>
                                                )}
                                            </div>
                                        ) : <p className="text-sm text-slate-500">No exam session for this class yet.</p>}
                                    </Section>
                                </div>
                                <Section title="Curriculum & coverage"
                                    hint={`Coverage ${allocation.curriculum.coverage.percent ?? '—'}% (${allocation.curriculum.coverage.taught} taught, ${allocation.curriculum.coverage.partial} partial of ${allocation.curriculum.coverage.total} topics).`}>
                                    {allocation.curriculum.topics.length ? (
                                        <ul className="divide-y divide-slate-100">
                                            {allocation.curriculum.topics.map(t => (
                                                <li key={t.id} className="flex flex-wrap items-center gap-2 py-2 text-sm">
                                                    <span className="min-w-0 flex-1">
                                                        <strong>{t.title}</strong>
                                                        {t.objectives && <span className="block text-xs text-slate-500">{t.objectives}</span>}
                                                    </span>
                                                    <span className="badge-gray">{t.status.replace('_', ' ')}</span>
                                                    {['taught', 'partial', 'postponed'].map(status => (
                                                        <button key={status} className="btn-secondary btn-sm min-h-11"
                                                            onClick={() => post('/teacher/secondary/curriculum-progress', {
                                                                class_id: allocation.class_id,
                                                                stream_id: allocation.stream_id ?? '',
                                                                subject_id: allocation.subject_id,
                                                                curriculum_topic_id: t.id, status,
                                                                taught_on: status === 'taught' ? today() : '',
                                                            })}>{status}</button>
                                                    ))}
                                                </li>
                                            ))}
                                        </ul>
                                    ) : <p className="text-sm text-slate-500">No curriculum topics for this subject yet. Ask your administrator to add them in Secondary Management.</p>}
                                </Section>
                                <Section title="Subject-period attendance"
                                    hint={dashboard.rules?.subject_period_attendance
                                        ? 'Mark this period for students in your class. Changes to saved entries go to your administrator as corrections.'
                                        : 'Subject-period attendance is switched off by your administrator.'}>
                                    <div className="mb-3 flex flex-wrap items-end gap-3">
                                        <Field label="Period"><Input value={periodLabel} onChange={e => setPeriodLabel(e.target.value)} /></Field>
                                        <Field label="Date"><Input type="date" value={periodDate} max={today()} onChange={e => setPeriodDate(e.target.value)} /></Field>
                                        <button className="btn-primary btn-sm min-h-11" onClick={submitPeriod}
                                            disabled={!dashboard.rules?.subject_period_attendance || !allocation.roster.length}>
                                            Save period register
                                        </button>
                                    </div>
                                    <div className="overflow-x-auto">
                                        <table className="w-full min-w-[420px] text-sm">
                                            <thead><tr className="text-left text-xs text-slate-500">
                                                <th className="py-2 pr-3">Student</th><th className="py-2">Status</th>
                                            </tr></thead>
                                            <tbody>
                                                {allocation.roster.map(s => (
                                                    <tr key={s.id} className="border-t border-slate-100">
                                                        <td className="py-2 pr-3">{s.full_name} <span className="text-xs text-slate-500">{s.admission_number}</span></td>
                                                        <td className="py-2">
                                                            <Select aria-label={`Status for ${s.full_name}`}
                                                                value={periodEntries[s.id] ?? 'present'}
                                                                onChange={e => setPeriodEntries({ ...periodEntries, [s.id]: e.target.value })}>
                                                                {['present', 'absent', 'late', 'excused'].map(v =>
                                                                    <option key={v} value={v}>{v}</option>)}
                                                            </Select>
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </Section>
                            </>)}
                        </div>
                    )}

                    {tab === 'class' && (
                        <div className="space-y-5">
                            {!scope && <div className="card p-5 text-sm text-slate-600">You are not a class teacher of a Secondary stream. Subject allocations live under the Subject Teacher tab.</div>}
                            {scope && (<>
                                <div className="flex flex-wrap items-center gap-3">
                                    <Select aria-label="Class stream" value={`${scope.class_id}:${scope.stream_id ?? ''}`}
                                        onChange={e => { setScopeKey(e.target.value); setRemarks({}); setPromotion({}); setClassComment('') }}>
                                        {class_scopes.map(s => (
                                            <option key={`${s.class_id}:${s.stream_id ?? ''}`} value={`${s.class_id}:${s.stream_id ?? ''}`}>{s.label}</option>
                                        ))}
                                    </Select>
                                    <Link className="btn-primary btn-sm min-h-11"
                                        href={`${urls.attendance}?class_id=${scope.class_id}${scope.stream_id ? `&stream_id=${scope.stream_id}` : ''}&date=${today()}`}>
                                        Daily register
                                    </Link>
                                    <span className="text-sm text-slate-600">
                                        Today: {scope.attendance_today.present} present · {scope.attendance_today.absent} absent · {scope.attendance_today.late} late · {scope.attendance_today.excused} excused
                                    </span>
                                </div>
                                {!!scope.attention.length && (
                                    <Section title="Needs attention">
                                        <ul className="space-y-1 text-sm">
                                            {scope.attention.map(a => (
                                                <li key={a.student_id}><strong>{a.name}</strong> ({a.admission_number}) — {a.reasons.join('; ')}</li>
                                            ))}
                                        </ul>
                                    </Section>
                                )}
                                <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                                    <Section title="Stream roster">
                                        <ul className="divide-y divide-slate-100">
                                            {scope.roster.map(s => (
                                                <li key={s.id} className="flex items-center gap-3 py-2 text-sm">
                                                    <Avatar name={s.full_name} photo={s.photo_url} />
                                                    <span className="min-w-0 flex-1">
                                                        <Link className="font-medium text-slate-900 underline" href={s.profile_url}>{s.full_name}</Link>
                                                        <span className="block text-xs text-slate-500">{s.admission_number}
                                                            {s.promotion_status ? ` · ${s.promotion_status}` : ''}</span>
                                                    </span>
                                                </li>
                                            ))}
                                        </ul>
                                    </Section>
                                    <Section title="Performance across subjects"
                                        hint={scope.exam ? `${scope.exam.name}${scope.performance?.position_scope ? ` · position scope: ${scope.performance.position_scope}` : ''}` : 'No exam session yet.'}>
                                        {scope.performance ? (<>
                                            <ul className="mb-3 space-y-1 text-sm">
                                                {scope.performance.subjects.map(s => (
                                                    <li key={s.subject_id}><strong>{s.name}</strong> — average {s.average ?? '—'}, highest {s.highest ?? '—'}, lowest {s.lowest ?? '—'} ({s.scored} scored)</li>
                                                ))}
                                            </ul>
                                            <div className="overflow-x-auto">
                                                <table className="w-full min-w-[420px] text-sm">
                                                    <thead><tr className="text-left text-xs text-slate-500">
                                                        <th className="py-2 pr-3">Student</th><th className="py-2 pr-3">Average</th>
                                                        <th className="py-2 pr-3">Mean grade</th><th className="py-2">Position</th>
                                                    </tr></thead>
                                                    <tbody>
                                                        {scope.performance.students.map(s => (
                                                            <tr key={s.student_id} className="border-t border-slate-100">
                                                                <td className="py-2 pr-3">{s.name}</td>
                                                                <td className="py-2 pr-3">{s.avg_score ?? '—'}%</td>
                                                                <td className="py-2 pr-3">{s.mean_grade ?? '—'}</td>
                                                                <td className="py-2">{s.position ? `${s.position} / ${s.class_size}` : '—'}</td>
                                                            </tr>
                                                        ))}
                                                    </tbody>
                                                </table>
                                            </div>
                                        </>) : <p className="text-sm text-slate-500">No results yet.</p>}
                                    </Section>
                                </div>
                                <Section title="Class-teacher remarks & promotion status"
                                    hint={`Preparation: ${scope.preparation.status.replace('_', ' ')}${scope.preparation.return_reason ? ` — returned: ${scope.preparation.return_reason}` : ''}. Remarks appear on report cards.`}>
                                    <Field label="Class comment">
                                        <Input value={classComment}
                                            placeholder={scope.preparation.class_teacher_comment ?? ''}
                                            onChange={e => setClassComment(e.target.value)} />
                                    </Field>
                                    <div className="mt-3 overflow-x-auto">
                                        <table className="w-full min-w-[560px] text-sm">
                                            <thead><tr className="text-left text-xs text-slate-500">
                                                <th className="py-2 pr-3">Student</th><th className="py-2 pr-3">Remark</th><th className="py-2">Promotion</th>
                                            </tr></thead>
                                            <tbody>
                                                {scope.roster.map(s => (
                                                    <tr key={s.id} className="border-t border-slate-100">
                                                        <td className="py-2 pr-3">{s.full_name}</td>
                                                        <td className="py-2 pr-3">
                                                            <Input aria-label={`Remark for ${s.full_name}`}
                                                                placeholder={s.remark ?? ''}
                                                                value={remarks[s.id] ?? ''}
                                                                onChange={e => setRemarks({ ...remarks, [s.id]: e.target.value })} />
                                                        </td>
                                                        <td className="py-2">
                                                            <Select aria-label={`Promotion for ${s.full_name}`}
                                                                value={promotion[s.id] ?? s.promotion_status ?? ''}
                                                                onChange={e => setPromotion({ ...promotion, [s.id]: e.target.value })}>
                                                                <option value="">—</option>
                                                                {['promoted', 'conditional', 'repeat', 'withdrawn', 'graduated'].map(v =>
                                                                    <option key={v} value={v}>{v}</option>)}
                                                            </Select>
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                    <div className="mt-3 flex flex-wrap gap-2">
                                        <button className="btn-secondary btn-sm min-h-11" onClick={() => submitRemarks(false)} disabled={!scope.exam}>Save draft</button>
                                        <button className="btn-primary btn-sm min-h-11" onClick={() => submitRemarks(true)} disabled={!scope.exam}>Submit for review</button>
                                    </div>
                                </Section>
                            </>)}
                        </div>
                    )}

                    {tab === 'lessons' && (
                        <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                            <Section title="Plan a lesson" hint="For a subject/class/stream allocated to you.">
                                <form className="space-y-3" onSubmit={e => {
                                    e.preventDefault()
                                    lessonForm.post('/teacher/secondary/lessons', { preserveScroll: true })
                                }}>
                                    <Field label="Allocation">
                                        <Select value={`${lessonForm.data.class_id}:${lessonForm.data.stream_id}:${lessonForm.data.subject_id}`}
                                            onChange={e => {
                                                const [class_id, stream_id, subject_id] = e.target.value.split(':')
                                                lessonForm.setData({ ...lessonForm.data, class_id, stream_id, subject_id })
                                            }}>
                                            <option value="::">Choose allocation</option>
                                            {subject_allocations.map(a => (
                                                <option key={a.key} value={`${a.class_id}:${a.stream_id ?? ''}:${a.subject_id}`}>{a.label}</option>
                                            ))}
                                        </Select>
                                    </Field>
                                    <Field label="Topic"><Input required value={lessonForm.data.topic}
                                        onChange={e => lessonForm.setData('topic', e.target.value)} /></Field>
                                    <Field label="Objectives"><Input value={lessonForm.data.objectives}
                                        onChange={e => lessonForm.setData('objectives', e.target.value)} /></Field>
                                    <Field label="Materials"><Input value={lessonForm.data.materials}
                                        onChange={e => lessonForm.setData('materials', e.target.value)} /></Field>
                                    <Field label="Activities"><Input value={lessonForm.data.activities}
                                        onChange={e => lessonForm.setData('activities', e.target.value)} /></Field>
                                    <div className="flex flex-wrap gap-3">
                                        <Field label="Date"><Input type="date" required value={lessonForm.data.planned_on}
                                            onChange={e => lessonForm.setData('planned_on', e.target.value)} /></Field>
                                        <Field label="Status">
                                            <Select value={lessonForm.data.completion_status}
                                                onChange={e => lessonForm.setData('completion_status', e.target.value)}>
                                                {['planned', 'completed', 'partial', 'postponed'].map(v =>
                                                    <option key={v} value={v}>{v}</option>)}
                                            </Select>
                                        </Field>
                                    </div>
                                    <button className="btn-primary btn-sm min-h-11" disabled={lessonForm.processing}>Save lesson plan</button>
                                </form>
                            </Section>
                            <Section title="My lesson plans">
                                {lessons?.data?.length ? (
                                    <ul className="divide-y divide-slate-100">
                                        {lessons.data.map(l => (
                                            <li key={l.id} className="flex flex-wrap items-center gap-2 py-2 text-sm">
                                                <span className="min-w-0 flex-1">
                                                    <strong>{l.topic}</strong>
                                                    <span className="block text-xs text-slate-500">
                                                        {l.planned_on} · {l.subject?.name ?? ''} · {l.school_class?.name ?? ''} {l.stream?.name ?? ''}
                                                    </span>
                                                </span>
                                                <span className="badge-gray">{l.completion_status}</span>
                                                <button className="btn-secondary btn-sm min-h-11"
                                                    onClick={() => router.put(`/teacher/secondary/lessons/${l.id}`,
                                                        { completion_status: 'completed' }, { preserveScroll: true })}>
                                                    Mark completed
                                                </button>
                                                <button className="btn-secondary btn-sm min-h-11"
                                                    onClick={() => router.delete(`/teacher/secondary/lessons/${l.id}`, { preserveScroll: true })}>
                                                    Delete
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                ) : <p className="text-sm text-slate-500">No lesson plans yet.</p>}
                            </Section>
                        </div>
                    )}

                    {tab === 'news' && (
                        <Section title="Announcements & calendar">
                            <AnnouncementList dashboard={dashboard} />
                        </Section>
                    )}
                </div>
            </AdminLayout>
        </>
    )
}

function AnnouncementList({ dashboard }) {
    return (
        <div className="space-y-4 text-sm">
            <div>
                <h4 className="mb-1 font-semibold text-slate-900">Announcements</h4>
                {dashboard.announcements?.length ? (
                    <ul className="space-y-2">{dashboard.announcements.map(a => (
                        <li key={a.id}><strong>{a.title}</strong>
                            <span className="block text-slate-600">{a.body}</span></li>
                    ))}</ul>
                ) : <p className="text-slate-500">No announcements.</p>}
            </div>
            <div>
                <h4 className="mb-1 font-semibold text-slate-900">Calendar</h4>
                {dashboard.events?.length ? (
                    <ul className="space-y-1">{dashboard.events.map(e => (
                        <li key={e.id}>{e.starts_on} — {e.title}
                            {e.is_school_closed ? ' (school closed)' : ''}</li>
                    ))}</ul>
                ) : <p className="text-slate-500">No upcoming events.</p>}
            </div>
        </div>
    )
}
