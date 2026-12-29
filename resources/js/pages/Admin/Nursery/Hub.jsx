import { Head, Link, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../../components/layout/AdminLayout'
import { Field, Input, Select } from '../../../components/ui'

const post = (url, data = {}) => router.post(url, data, { preserveScroll: true })
const STATUSES = ['pending', 'active', 'suspended', 'withdrawn', 'transferred', 'graduated', 'inactive', 'archived']

function Section({ title, children, hint }) {
    return (
        <section className="panel px-5 py-5">
            <h3 className="panel-title">{title}</h3>
            {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
            <div className="mt-4">{children}</div>
        </section>
    )
}

export default function NurseryHub(props) {
    const { sessions = [], events = [], classes = [], teachers = [], subjects = [],
        curriculum = [], allocations = [], pupils = [], components = [],
        ratingOptions = [], transitions = [], primaryInitialized,
        attendanceOverview = [], auditLogs = [], settings = {},
        correctionRequests = [], registerStates = [], alumni = [] } = props
    const [tab, setTab] = useState('overview')
    const sessionForm = useForm({ name: '', start_year: new Date().getFullYear(), end_year: new Date().getFullYear() + 1, start_date: '', end_date: '', activate: false })
    const termForm = useForm({ academic_session_id: sessions[0]?.id ?? '', name: 'First Term', sequence: 1, start_date: '', end_date: '', resumption_date: '', assessment_start_date: '', assessment_end_date: '', result_publication_date: '', activate: false })
    const eventForm = useForm({ title: '', category: 'holiday', starts_on: '', ends_on: '', is_school_closed: true, visibility: 'all', is_published: true, description: '' })
    const topicForm = useForm({ subject_id: subjects[0]?.id ?? '', title: '', objectives: '', resources: '', sequence: 1 })
    const componentForm = useForm({ name: '', code: '', max_score: 20, sequence: components.length + 1 })
    const ratingForm = useForm({ code: '', label: '', sort_order: ratingOptions.length + 1 })
    const settingsForm = useForm({ admission_number_format: settings.admission_number_format ?? '', pin_expiry_days: settings.pin_expiry_days ?? 90 })
    const [allocTeacher, setAllocTeacher] = useState({})
    const [editingTerm, setEditingTerm] = useState(null)
    const [report, setReport] = useState({ type: 'pupils', format: 'csv', class_id: '', status: '', from: '', to: '' })
    const totalMax = components.filter(c => c.is_active).reduce((sum, c) => sum + Number(c.max_score), 0)

    const tabs = [['overview', 'Overview'], ['calendar', 'Sessions, Terms & Events'], ['classes', 'Classes & Teachers'],
        ['curriculum', 'Subjects & Curriculum'], ['assessment', 'Assessment Config'], ['pupils', 'Pupils & Promotion'],
        ['reports', 'Reports, Settings & Audit']]

    return (
        <>
            <Head title="Nursery Management" />
            <AdminLayout title="Nursery Management">
                <div className="space-y-5">
                    <div>
                        <p className="eyebrow">Nursery module</p>
                        <h2 className="mt-1 text-[22px] font-semibold text-slate-900">Nursery management</h2>
                        <p className="mt-1 text-sm text-slate-500">
                            Sessions, terms, holidays, classes, curriculum, assessment and promotion for Nursery only.
                            {' '}<Link className="underline" href="/admin/nursery-framework">Developmental framework</Link>
                            {' · '}<Link className="underline" href="/admin/attendance">Attendance register</Link>
                            {' · '}<Link className="underline" href="/admin/results">Results</Link>
                            {' · '}<Link className="underline" href="/admin/report-cards">Report cards</Link>
                            {' · '}<Link className="underline" href="/admin/pins">PINs</Link>
                            {' · '}<Link className="underline" href="/admin/cms/announcements">Announcements</Link>
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2" role="tablist">
                        {tabs.map(([key, label]) => (
                            <button key={key} role="tab" aria-selected={tab === key} onClick={() => setTab(key)}
                                className={tab === key ? 'btn-primary btn-sm' : 'btn-secondary btn-sm'}>{label}</button>
                        ))}
                    </div>

                    {tab === 'overview' && (
                        <Section title="Attendance today by class">
                            <div className="overflow-x-auto"><table className="table"><thead><tr><th>Class</th><th>Pupils</th><th>Present</th><th>Absent</th><th>Late</th><th>Excused</th><th>Marked</th></tr></thead>
                                <tbody>{attendanceOverview.map(r => (
                                    <tr key={r.class_id}><td>{r.class_name}</td><td>{r.pupils}</td><td>{r.present}</td><td>{r.absent}</td><td>{r.late}</td><td>{r.excused}</td><td>{r.marked}</td></tr>
                                ))}</tbody></table></div>
                            <RegisterStateForm classes={classes} registerStates={registerStates} />
                            <p className="mt-3 text-sm text-slate-600">
                                {classes.filter(c => c.is_active && !c.primary_teacher).length > 0
                                    ? `Classes without a class teacher: ${classes.filter(c => c.is_active && !c.primary_teacher).map(c => c.name).join(', ')}`
                                    : 'Every active class has a class teacher.'}
                            </p>
                        </Section>
                    )}

                    {tab === 'overview' && (
                        <Section title="Pupil-record correction requests" hint="Teachers request; only you apply changes to pupil records.">
                            {correctionRequests.length ? (
                                <ul className="space-y-2 text-sm">{correctionRequests.map(r => (
                                    <li key={r.id} className="rounded-lg border border-slate-200 p-3">
                                        <strong>{r.student?.first_name} {r.student?.last_name}</strong> ({r.student?.admission_number}) · {r.school_class?.name}
                                        <span className="block text-slate-600">{r.field}: “{r.current_value ?? '—'}” → “{r.requested_value}” — {r.reason}</span>
                                        <span className="block text-xs text-slate-500">Requested by {r.teacher?.first_name} {r.teacher?.last_name}</span>
                                        {r.status === 'pending' ? (
                                            <span className="mt-2 flex gap-2">
                                                <button className="btn-primary btn-sm min-h-11" onClick={() => post(`/admin/nursery/correction-requests/${r.id}/decide`, { decision: 'approved' })}>Approve & apply</button>
                                                <button className="btn-secondary btn-sm min-h-11" onClick={() => post(`/admin/nursery/correction-requests/${r.id}/decide`, { decision: 'rejected' })}>Reject</button>
                                            </span>
                                        ) : <span className="badge-gray">{r.status}</span>}
                                    </li>
                                ))}</ul>
                            ) : <p className="text-sm text-slate-500">No correction requests.</p>}
                        </Section>
                    )}

                    {tab === 'calendar' && (<>
                        <Section title="Academic sessions" hint="One active session at a time in Nursery; closing preserves history.">
                            <ul className="space-y-2 text-sm">{sessions.map(s => (
                                <li key={s.id} className="flex flex-wrap items-center gap-2">
                                    <strong>{s.name}</strong><span className="badge-gray">{s.status ?? (s.is_current ? 'active' : 'closed')}</span>
                                    <span className="text-slate-500">{s.start_date ?? ''} – {s.end_date ?? ''}</span>
                                    {!s.is_current && <button className="btn-secondary btn-sm" onClick={() => post(`/admin/nursery/sessions/${s.id}/activate`)}>Activate</button>}
                                    {s.status !== 'closed' && <button className="btn-ghost btn-sm text-red-600" onClick={() => post(`/admin/nursery/sessions/${s.id}/close`)}>Close</button>}
                                    <span className="w-full text-xs text-slate-500">{(s.terms ?? []).map(t =>
                                        `${t.name} (${t.status ?? (t.is_current ? 'active' : 'upcoming')}${t.result_publication_date ? `, results ${t.result_publication_date}` : ''})`).join(' · ')}</span>
                                </li>))}</ul>
                            <form className="mt-4 grid gap-3 sm:grid-cols-3" onSubmit={e => { e.preventDefault(); sessionForm.post('/admin/nursery/sessions', { preserveScroll: true }) }}>
                                <Field label="Session name" error={sessionForm.errors.name}><Input value={sessionForm.data.name} onChange={e => sessionForm.setData('name', e.target.value)} placeholder="2026/2027" /></Field>
                                <Field label="Start year"><Input type="number" value={sessionForm.data.start_year} onChange={e => sessionForm.setData('start_year', e.target.value)} /></Field>
                                <Field label="End year"><Input type="number" value={sessionForm.data.end_year} onChange={e => sessionForm.setData('end_year', e.target.value)} /></Field>
                                <Field label="Start date"><Input type="date" value={sessionForm.data.start_date} onChange={e => sessionForm.setData('start_date', e.target.value)} /></Field>
                                <Field label="End date"><Input type="date" value={sessionForm.data.end_date} onChange={e => sessionForm.setData('end_date', e.target.value)} /></Field>
                                <label className="flex items-end gap-2 text-sm"><input type="checkbox" checked={sessionForm.data.activate} onChange={e => sessionForm.setData('activate', e.target.checked)} /> Activate now</label>
                                <button className="btn-primary btn-sm w-fit" disabled={sessionForm.processing}>Create session</button>
                            </form>
                        </Section>
                        <Section title={editingTerm ? `Edit term — ${editingTerm.name}` : 'Add term'}>
                            <form className="grid gap-3 sm:grid-cols-3" onSubmit={e => { e.preventDefault();
                                if (editingTerm) termForm.put(`/admin/nursery/terms/${editingTerm.id}`, { preserveScroll: true, onSuccess: () => setEditingTerm(null) })
                                else termForm.post('/admin/nursery/terms', { preserveScroll: true }) }}>
                                <Field label="Session"><Select value={termForm.data.academic_session_id} onChange={e => termForm.setData('academic_session_id', e.target.value)}>
                                    {sessions.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>
                                <Field label="Term name"><Input value={termForm.data.name} onChange={e => termForm.setData('name', e.target.value)} /></Field>
                                <Field label="Sequence"><Input type="number" min="1" max="6" value={termForm.data.sequence} onChange={e => termForm.setData('sequence', e.target.value)} /></Field>
                                {[['start_date', 'Start'], ['end_date', 'End'], ['resumption_date', 'Resumption'], ['assessment_start_date', 'Assessment starts'], ['assessment_end_date', 'Assessment ends'], ['result_publication_date', 'Results published']].map(([k, label]) => (
                                    <Field key={k} label={label}><Input type="date" value={termForm.data[k]} onChange={e => termForm.setData(k, e.target.value)} /></Field>
                                ))}
                                <label className="flex items-end gap-2 text-sm"><input type="checkbox" checked={termForm.data.activate} onChange={e => termForm.setData('activate', e.target.checked)} /> Activate now</label>
                                <span className="flex gap-2">
                                    <button className="btn-primary btn-sm w-fit" disabled={termForm.processing}>{editingTerm ? 'Update term' : 'Save term'}</button>
                                    {editingTerm && <button type="button" className="btn-secondary btn-sm w-fit" onClick={() => setEditingTerm(null)}>Cancel edit</button>}
                                </span>
                            </form>
                            <div className="mt-3 flex flex-wrap gap-2">{sessions.flatMap(s => (s.terms ?? []).map(t => (
                                <span key={t.id} className="text-xs">{s.name} {t.name}
                                    <button className="btn-ghost btn-sm" onClick={() => { setEditingTerm(t); termForm.setData({
                                        academic_session_id: s.id, name: t.name, sequence: t.sequence,
                                        start_date: t.start_date?.slice(0, 10) ?? '', end_date: t.end_date?.slice(0, 10) ?? '',
                                        resumption_date: t.resumption_date?.slice(0, 10) ?? '',
                                        assessment_start_date: t.assessment_start_date?.slice(0, 10) ?? '',
                                        assessment_end_date: t.assessment_end_date?.slice(0, 10) ?? '',
                                        result_publication_date: t.result_publication_date?.slice(0, 10) ?? '', activate: false }) }}>Edit dates</button>
                                    {!t.is_current && <button className="btn-ghost btn-sm" onClick={() => post(`/admin/nursery/terms/${t.id}/activate`)}>Activate</button>}
                                    <button className="btn-ghost btn-sm text-red-600" onClick={() => post(`/admin/nursery/terms/${t.id}/close`)}>Close</button>
                                </span>)))}</div>
                        </Section>
                        <Section title="Holidays & events" hint="School-closed events block attendance marking (admin override with reason still possible).">
                            <ul className="space-y-1 text-sm">{events.map(e => (
                                <li key={e.id} className="flex flex-wrap gap-2"><strong>{e.title}</strong>
                                    <span className="badge-gray">{e.category}</span><span>{e.starts_on} – {e.ends_on}</span>
                                    {e.is_school_closed ? <span className="badge-red">School closed</span> : null}
                                    <span className="text-slate-500">{e.visibility}{e.is_published ? ' · published' : ' · draft'}</span>
                                    <button className="btn-ghost btn-sm text-red-600" onClick={() => router.delete(`/admin/nursery/events/${e.id}`, { preserveScroll: true })}>Delete</button>
                                </li>))}</ul>
                            <form className="mt-4 grid gap-3 sm:grid-cols-3" onSubmit={e => { e.preventDefault(); eventForm.post('/admin/nursery/events', { preserveScroll: true }) }}>
                                <Field label="Title"><Input value={eventForm.data.title} onChange={e => eventForm.setData('title', e.target.value)} /></Field>
                                <Field label="Category"><Select value={eventForm.data.category} onChange={e => eventForm.setData('category', e.target.value)}>
                                    {['holiday', 'midterm', 'exam', 'event', 'meeting', 'other'].map(c => <option key={c}>{c}</option>)}</Select></Field>
                                <Field label="Visibility"><Select value={eventForm.data.visibility} onChange={e => eventForm.setData('visibility', e.target.value)}>
                                    {['all', 'teachers', 'pupils', 'admin', 'public'].map(c => <option key={c}>{c}</option>)}</Select></Field>
                                <Field label="Starts"><Input type="date" value={eventForm.data.starts_on} onChange={e => eventForm.setData('starts_on', e.target.value)} /></Field>
                                <Field label="Ends"><Input type="date" value={eventForm.data.ends_on} onChange={e => eventForm.setData('ends_on', e.target.value)} /></Field>
                                <label className="flex items-end gap-2 text-sm"><input type="checkbox" checked={eventForm.data.is_school_closed} onChange={e => eventForm.setData('is_school_closed', e.target.checked)} /> School closed</label>
                                <label className="flex items-end gap-2 text-sm"><input type="checkbox" checked={eventForm.data.is_published} onChange={e => eventForm.setData('is_published', e.target.checked)} /> Published</label>
                                <button className="btn-primary btn-sm w-fit" disabled={eventForm.processing}>Add event</button>
                            </form>
                        </Section>
                    </>)}

                    {tab === 'classes' && (<>
                        <Section title="Nursery classes" hint="Nursery 1, 2 and 3 with capacity, session availability and one primary class teacher each.">
                            <button className="btn-secondary btn-sm mb-3" onClick={() => post('/admin/nursery/classes/ensure')}>Ensure Nursery 1–3 exist</button>
                            <div className="space-y-3">{classes.map(c => (
                                <div key={c.id} className="rounded-lg border border-slate-200 p-3 text-sm">
                                    <strong>{c.name}</strong> · {c.pupils} pupil(s){c.capacity ? ` / capacity ${c.capacity}` : ''} · {c.is_active ? 'active' : 'inactive'}
                                    <span className="block text-slate-600">Class teacher: {c.primary_teacher ?? '— unassigned'}</span>
                                    <div className="mt-2 flex flex-wrap items-end gap-2">
                                        <Select aria-label={`Teacher for ${c.name}`} value={allocTeacher[c.id] ?? c.primary_teacher_id ?? ''}
                                            onChange={e => setAllocTeacher({ ...allocTeacher, [c.id]: e.target.value })}>
                                            <option value="">No class teacher</option>
                                            {teachers.map(t => <option key={t.id} value={t.id}>{t.first_name} {t.last_name}</option>)}
                                        </Select>
                                        <button className="btn-primary btn-sm" onClick={() => post(`/admin/nursery/classes/${c.id}/allocate-teacher`,
                                            { teacher_id: allocTeacher[c.id] || null, reason: 'Allocated from Nursery hub' })}>Allocate</button>
                                        <Link className="btn-secondary btn-sm" href={`/admin/classes/${c.id}/edit`}>Edit class</Link>
                                    </div>
                                    <AvailabilityForm classRow={c} sessions={sessions} />
                                </div>))}</div>
                        </Section>
                        <Section title="Allocation history">
                            <ul className="space-y-1 text-sm">{allocations.map(a => (
                                <li key={a.id}>{a.school_class?.name}: {a.previous_teacher ? `${a.previous_teacher.first_name} ${a.previous_teacher.last_name} → ` : ''}
                                    {a.teacher ? `${a.teacher.first_name} ${a.teacher.last_name}` : 'unassigned'}
                                    {' '}from {a.effective_from}{a.effective_to ? ` to ${a.effective_to}` : ''}{a.reason ? ` (${a.reason})` : ''}</li>
                            ))}</ul>
                        </Section>
                    </>)}

                    {tab === 'curriculum' && (<>
                        <Section title="Subject catalogue (Nursery, once)" hint="Manage subjects and class availability in Subjects; curriculum topics live here.">
                            <ul className="text-sm">{subjects.map(s => <li key={s.id}>{s.name} ({s.code}) · max {s.max_mark} · {s.is_active ? 'active' : 'inactive'}</li>)}</ul>
                            <Link className="btn-secondary btn-sm mt-2 inline-flex" href="/admin/subjects">Manage subjects & class availability</Link>
                        </Section>
                        <Section title="Curriculum topics">
                            <ul className="space-y-1 text-sm">{curriculum.map(t => (
                                <li key={t.id}><strong>{subjects.find(s => s.id === t.subject_id)?.name ?? 'Subject'}</strong> #{t.sequence} {t.title}
                                    {t.objectives ? <span className="block text-slate-500">{t.objectives}</span> : null}
                                    <button className="btn-ghost btn-sm text-red-600" onClick={() => router.delete(`/admin/nursery/curriculum/${t.id}`, { preserveScroll: true })}>Delete</button>
                                </li>))}</ul>
                            <form className="mt-4 grid gap-3 sm:grid-cols-2" onSubmit={e => { e.preventDefault(); topicForm.post('/admin/nursery/curriculum', { preserveScroll: true }) }}>
                                <Field label="Subject"><Select value={topicForm.data.subject_id} onChange={e => topicForm.setData('subject_id', e.target.value)}>
                                    {subjects.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>
                                <Field label="Topic"><Input value={topicForm.data.title} onChange={e => topicForm.setData('title', e.target.value)} /></Field>
                                <Field label="Objectives"><Input value={topicForm.data.objectives} onChange={e => topicForm.setData('objectives', e.target.value)} /></Field>
                                <Field label="Resources"><Input value={topicForm.data.resources} onChange={e => topicForm.setData('resources', e.target.value)} /></Field>
                                <Field label="Sequence"><Input type="number" min="1" value={topicForm.data.sequence} onChange={e => topicForm.setData('sequence', e.target.value)} /></Field>
                                <button className="btn-primary btn-sm w-fit self-end" disabled={topicForm.processing}>Add topic</button>
                            </form>
                        </Section>
                    </>)}

                    {tab === 'assessment' && (<>
                        <Section title={`Academic components (total max ${totalMax})`} hint="Result review, approval/return and publication happen in the review queue and report cards.">
                            <ul className="text-sm">{components.map(c => (
                                <li key={c.id}>{c.sequence}. {c.name} ({c.code}) — max {c.max_score} {c.is_active ? '' : '(inactive)'}
                                    {c.is_active && <button className="btn-ghost btn-sm text-red-600" onClick={() => router.delete(`/admin/nursery/assessment-components/${c.id}`, { preserveScroll: true })}>Deactivate</button>}
                                </li>))}</ul>
                            <form className="mt-4 grid gap-3 sm:grid-cols-4" onSubmit={e => { e.preventDefault(); componentForm.post('/admin/nursery/assessment-components', { preserveScroll: true }) }}>
                                <Field label="Name"><Input value={componentForm.data.name} onChange={e => componentForm.setData('name', e.target.value)} /></Field>
                                <Field label="Code"><Input value={componentForm.data.code} onChange={e => componentForm.setData('code', e.target.value)} /></Field>
                                <Field label="Max score"><Input type="number" step="0.5" value={componentForm.data.max_score} onChange={e => componentForm.setData('max_score', e.target.value)} /></Field>
                                <Field label="Sequence"><Input type="number" min="1" value={componentForm.data.sequence} onChange={e => componentForm.setData('sequence', e.target.value)} /></Field>
                                <button className="btn-primary btn-sm w-fit" disabled={componentForm.processing}>Save component</button>
                            </form>
                            <div className="mt-3 flex gap-2">
                                <Link className="btn-secondary btn-sm" href="/admin/ops">Review / approve / return submissions</Link>
                                <Link className="btn-secondary btn-sm" href="/admin/nursery-framework">Developmental summaries</Link>
                            </div>
                        </Section>
                        <Section title="Developmental ratings (non-numeric)">
                            <ul className="text-sm">{ratingOptions.map(r => (
                                <li key={r.id}>{r.sort_order}. {r.label} ({r.code}) {r.is_active ? '' : '(inactive)'}
                                    {r.is_active && <button className="btn-ghost btn-sm text-red-600" onClick={() => router.delete(`/admin/nursery/rating-options/${r.id}`, { preserveScroll: true })}>Deactivate</button>}
                                </li>))}</ul>
                            <form className="mt-4 grid gap-3 sm:grid-cols-3" onSubmit={e => { e.preventDefault(); ratingForm.post('/admin/nursery/rating-options', { preserveScroll: true }) }}>
                                <Field label="Label"><Input value={ratingForm.data.label} onChange={e => ratingForm.setData('label', e.target.value)} /></Field>
                                <Field label="Code"><Input value={ratingForm.data.code} onChange={e => ratingForm.setData('code', e.target.value)} /></Field>
                                <Field label="Order"><Input type="number" min="1" value={ratingForm.data.sort_order} onChange={e => ratingForm.setData('sort_order', e.target.value)} /></Field>
                                <button className="btn-primary btn-sm w-fit" disabled={ratingForm.processing}>Save rating</button>
                            </form>
                        </Section>
                    </>)}

                    {tab === 'pupils' && (<>
                        <Section title="Pupils" hint="Medical, allergy and authorized-pickup details are administrator-only. Full profile editing is on each pupil's page.">
                            <div className="overflow-x-auto"><table className="table"><thead><tr><th>Pupil</th><th>Admission No</th><th>Class</th><th>Status</th><th>Guardian</th><th>Medical / pickup</th><th>Actions</th></tr></thead>
                                <tbody>{pupils.map(p => (
                                    <tr key={p.id}><td><Link className="underline" href={`/admin/students/${p.id}`}>{p.first_name} {p.last_name}</Link></td>
                                        <td className="font-mono text-xs">{p.admission_number}</td><td>{p.class?.name ?? '—'}</td>
                                        <td><Select aria-label={`Status for ${p.first_name}`} value={p.status}
                                            onChange={e => post(`/admin/nursery/pupils/${p.id}/status`, { status: e.target.value })}>
                                            {STATUSES.map(s => <option key={s}>{s}</option>)}</Select></td>
                                        <td className="text-xs">{p.guardian_name}<br />{p.guardian_phone}</td>
                                        <td className="text-xs">{[p.medical_conditions, p.allergies].filter(Boolean).join(' · ') || '—'}
                                            {Array.isArray(p.authorized_pickup_persons) && p.authorized_pickup_persons.length
                                                ? <span className="block">Pickup: {p.authorized_pickup_persons.map(x => x.name).join(', ')}</span> : null}</td>
                                        <td>{/Nursery\s*3/i.test(p.class?.name ?? '') && (
                                            <button className="btn-secondary btn-sm" onClick={() => post(`/admin/nursery/pupils/${p.id}/transition`, {})}>
                                                {primaryInitialized ? 'Send to Primary' : 'Record Primary eligibility'}</button>)}</td>
                                    </tr>))}</tbody></table></div>
                            <Link className="btn-primary btn-sm mt-3 inline-flex" href="/admin/students/create">Admit pupil</Link>
                        </Section>
                        <Section title="Promotion & Primary transitions" hint="Nursery 1→2→3 uses Promotions; Nursery 3→Primary is a controlled transition the Primary administrator accepts.">
                            <Link className="btn-secondary btn-sm" href="/admin/promotions">Promote within Nursery</Link>
                            <ul className="mt-3 space-y-1 text-sm">{transitions.map(t => (
                                <li key={t.id}>{t.student?.first_name} {t.student?.last_name} ({t.student?.admission_number}) from {t.from_class?.name ?? 'Nursery 3'} → Primary: <strong>{t.status}</strong></li>
                            ))}</ul>
                            {!primaryInitialized && <p className="mt-2 text-xs text-amber-700">Primary module is not initialized yet — transitions are recorded as eligibility only.</p>}
                        </Section>
                        <Section title="Session rollover wizard (returning pupils)" hint="Step 1 choose the target session, step 2 preview who moves where (capacity warnings shown), step 3 confirm. Enrolls active pupils as returning; history is preserved.">
                            <RolloverForm sessions={sessions} classes={classes} />
                        </Section>
                        <Section title="Alumni & archived pupils" hint="Graduated, withdrawn, transferred and archived pupils. Their history, results and report cards are preserved.">
                            {alumni.length ? (
                                <div className="overflow-x-auto"><table className="table">
                                    <thead><tr><th>Pupil</th><th>Admission No</th><th>Last class</th><th>Status</th><th>Admitted</th></tr></thead>
                                    <tbody>{alumni.map(p => (
                                        <tr key={p.id}><td><Link className="underline" href={`/admin/students/${p.id}`}>{p.first_name} {p.last_name}</Link></td>
                                            <td className="font-mono text-xs">{p.admission_number}</td><td>{p.class?.name ?? '—'}</td>
                                            <td><span className="badge-gray">{p.status}</span></td><td>{String(p.admission_date ?? '').slice(0, 10)}</td></tr>
                                    ))}</tbody></table></div>
                            ) : <p className="text-sm text-slate-500">No alumni or archived pupils yet.</p>}
                        </Section>
                    </>)}

                    {tab === 'reports' && (<>
                        <Section title="Reports (PDF / Excel CSV)">
                            <div className="grid gap-3 sm:grid-cols-3">
                                <Field label="Report"><Select value={report.type} onChange={e => setReport({ ...report, type: e.target.value })}>
                                    <option value="pupils">Pupils</option><option value="attendance">Attendance</option><option value="results">Results (no ranking)</option></Select></Field>
                                <Field label="Format"><Select value={report.format} onChange={e => setReport({ ...report, format: e.target.value })}>
                                    <option value="csv">Excel (CSV)</option><option value="pdf">PDF</option></Select></Field>
                                <Field label="Class"><Select value={report.class_id} onChange={e => setReport({ ...report, class_id: e.target.value })}>
                                    <option value="">All classes</option>{classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}</Select></Field>
                                <Field label="Status (pupils)"><Select value={report.status} onChange={e => setReport({ ...report, status: e.target.value })}>
                                    <option value="">Any</option>{STATUSES.map(s => <option key={s}>{s}</option>)}</Select></Field>
                                <Field label="From (attendance)"><Input type="date" value={report.from} onChange={e => setReport({ ...report, from: e.target.value })} /></Field>
                                <Field label="To (attendance)"><Input type="date" value={report.to} onChange={e => setReport({ ...report, to: e.target.value })} /></Field>
                            </div>
                            <a className="btn-primary btn-sm mt-3 inline-flex"
                                href={`/admin/nursery/report?${new URLSearchParams(Object.fromEntries(Object.entries(report).filter(([, v]) => v !== '')))}`}>
                                Download report</a>
                        </Section>
                        <Section title="Nursery settings">
                            <form className="grid gap-3 sm:grid-cols-2" onSubmit={e => { e.preventDefault(); settingsForm.post('/admin/nursery/settings', { preserveScroll: true }) }}>
                                <Field label="Admission number format" hint="Tokens {YYYY} {YY} {SEQ:3}. Blank = NUR/{YYYY}/{SEQ:3}">
                                    <Input value={settingsForm.data.admission_number_format} onChange={e => settingsForm.setData('admission_number_format', e.target.value)} placeholder="NUR/{YYYY}/{SEQ:3}" /></Field>
                                <Field label="Report PIN expiry (days)">
                                    <Input type="number" min="1" max="365" value={settingsForm.data.pin_expiry_days} onChange={e => settingsForm.setData('pin_expiry_days', e.target.value)} /></Field>
                                <button className="btn-primary btn-sm w-fit" disabled={settingsForm.processing}>Save settings</button>
                            </form>
                        </Section>
                        <Section title="Audit log">
                            <ul className="space-y-1 text-sm">{auditLogs.map(a => (
                                <li key={a.id}><span className="text-slate-400">{a.created_at}</span> {a.action}{a.entity_type ? ` · ${a.entity_type}` : ''}</li>
                            ))}</ul>
                        </Section>
                    </>)}
                </div>
            </AdminLayout>
        </>
    )
}

function AvailabilityForm({ classRow, sessions }) {
    const [sessionId, setSessionId] = useState(sessions[0]?.id ?? '')
    const [capacity, setCapacity] = useState(classRow.capacity ?? '')
    const [available, setAvailable] = useState(true)
    if (!sessions.length) return null
    return (
        <div className="mt-2 flex flex-wrap items-end gap-2 text-xs">
            <span className="text-slate-500">Session availability:</span>
            <Select aria-label="Session" value={sessionId} onChange={e => setSessionId(e.target.value)}>
                {sessions.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
            </Select>
            <Input aria-label="Capacity override" type="number" min="1" className="w-24" value={capacity}
                onChange={e => setCapacity(e.target.value)} placeholder="Capacity" />
            <label className="flex items-center gap-1"><input type="checkbox" checked={available}
                onChange={e => setAvailable(e.target.checked)} /> Available</label>
            <button className="btn-secondary btn-sm" onClick={() => post(
                `/admin/nursery/classes/${classRow.id}/availability`,
                { academic_session_id: sessionId, capacity: capacity || null, is_available: available })}>
                Save availability</button>
            {(classRow.availability ?? []).map(a => (
                <span key={a.id} className="badge-gray">
                    {sessions.find(s => s.id === a.academic_session_id)?.name ?? a.academic_session_id}:
                    {a.is_available ? ' available' : ' unavailable'}{a.capacity ? ` · cap ${a.capacity}` : ''}
                </span>
            ))}
        </div>
    )
}

function RolloverForm({ sessions, classes }) {
    const [sessionId, setSessionId] = useState(sessions[0]?.id ?? '')
    const [preview, setPreview] = useState(null)
    const [error, setError] = useState('')
    const nextOf = (name) => classes.find(c => c.name === ({ 'Nursery 1': 'Nursery 2', 'Nursery 2': 'Nursery 3', 'Nursery 3': 'Nursery 3' }[name]))?.id
    const map = Object.fromEntries(classes.filter(c => nextOf(c.name)).map(c => [c.id, nextOf(c.name)]))
    const loadPreview = async () => {
        setError('')
        const params = new URLSearchParams({ academic_session_id: sessionId })
        Object.entries(map).forEach(([from, to]) => params.append(`map[${from}]`, to))
        try {
            const res = await fetch(`/admin/nursery/rollover/preview?${params}`, { headers: { Accept: 'application/json' } })
            if (!res.ok) throw new Error('Preview failed')
            setPreview(await res.json())
        } catch { setError('Could not load the rollover preview. Check the target session and try again.') }
    }
    return (
        <div className="space-y-3">
            <div className="flex flex-wrap items-end gap-2">
                <Field label="1. Target session"><Select value={sessionId} onChange={e => { setSessionId(e.target.value); setPreview(null) }}>
                    {sessions.map(s => <option key={s.id} value={s.id}>{s.name}{s.is_current ? ' (current)' : ''}</option>)}</Select></Field>
                <button className="btn-secondary btn-sm min-h-11" disabled={!sessionId} onClick={loadPreview}>2. Preview rollover</button>
            </div>
            {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
            {preview && (
                <div className="overflow-x-auto">
                    <table className="table">
                        <thead><tr><th>From</th><th>To</th><th>Pupils moving</th><th>Already enrolled</th><th>Capacity</th></tr></thead>
                        <tbody>{preview.rows.map((r, i) => (
                            <tr key={i} className={r.over_capacity ? 'bg-red-50' : ''}>
                                <td>{r.from_class}</td><td>{r.to_class}</td><td>{r.pupils}</td>
                                <td>{r.already_enrolled}</td>
                                <td>{r.capacity ?? '—'}{r.over_capacity && <span className="ml-2 badge-red">over capacity</span>}</td>
                            </tr>
                        ))}</tbody>
                    </table>
                    <button className="btn-primary btn-sm mt-3 min-h-11"
                        onClick={() => post('/admin/nursery/rollover', { academic_session_id: sessionId, map })}>
                        3. Confirm rollover into {preview.session}</button>
                </div>
            )}
        </div>
    )
}

function RegisterStateForm({ classes, registerStates }) {
    const [classId, setClassId] = useState(classes[0]?.id ?? '')
    const [date, setDate] = useState(new Date().toISOString().slice(0, 10))
    return (
        <div className="mt-4 border-t border-slate-100 pt-3">
            <p className="text-sm font-medium text-slate-800">Register lock / reopen</p>
            <p className="text-xs text-slate-500">Locking a day stops teacher edits until you reopen it. Corrections already approved stay applied.</p>
            <div className="mt-2 flex flex-wrap items-end gap-2">
                <Field label="Class"><Select value={classId} onChange={e => setClassId(e.target.value)}>
                    {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}</Select></Field>
                <Field label="Date"><Input type="date" value={date} onChange={e => setDate(e.target.value)} /></Field>
                <button className="btn-secondary btn-sm min-h-11" disabled={!classId}
                    onClick={() => post('/admin/nursery/attendance/register-state', { class_id: classId, date, status: 'locked' })}>Lock register</button>
                <button className="btn-primary btn-sm min-h-11" disabled={!classId}
                    onClick={() => post('/admin/nursery/attendance/register-state', { class_id: classId, date, status: 'open' })}>Reopen register</button>
            </div>
            {!!registerStates.length && (
                <ul className="mt-2 space-y-1 text-xs text-slate-500">{registerStates.slice(0, 8).map(s => (
                    <li key={s.id}>{s.school_class?.name} · {String(s.date).slice(0, 10)} · <strong>{s.status}</strong></li>
                ))}</ul>
            )}
        </div>
    )
}
