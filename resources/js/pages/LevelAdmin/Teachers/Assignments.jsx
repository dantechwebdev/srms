import { Head, Link, router, useForm, usePage } from '@inertiajs/react'

function Field({ label, error, children }) {
    return (
        <label className="block space-y-1">
            <span className="text-sm font-medium text-slate-700">{label}</span>
            {children}
            {error && <span className="form-error">{error}</span>}
        </label>
    )
}

function classLabel(item) {
    return item.name + (item.section && item.section !== 'general' ? ' · ' + item.section : '')
}

export default function TeacherAssignments({ schoolLevel, subjectTeacherAllocation = false, session, terms = [], currentTermId, classes = [], teachers = [], subjects = [], streams = [], assignments = [], history = [] }) {
    const { flash } = usePage().props
    const classTeacherForm = useForm({ teacher_id: '', class_id: '', term_id: currentTermId ?? '', replace_existing: false })
    const subjectTeacherForm = useForm({ teacher_id: '', class_id: '', subject_id: '', stream_id: '', term_id: currentTermId ?? '' })

    const classTeacherSubmit = e => {
        e.preventDefault()
        classTeacherForm.post('/level-admin/teachers/class-teacher')
    }

    const subjectTeacherSubmit = e => {
        e.preventDefault()
        subjectTeacherForm.post('/level-admin/teachers/subject')
    }

    const classStreams = streams.filter(stream => String(stream.class_id) === String(subjectTeacherForm.data.class_id))
    const classTeacherClass = classes.find(item => String(item.id) === String(classTeacherForm.data.class_id))
    const subjectTeacherClass = classes.find(item => String(item.id) === String(subjectTeacherForm.data.class_id))
    const isEligibleForClass = (teacher, selectedClass) => !!selectedClass && (teacher.level_eligibilities ?? []).some(row =>
        Number(row.school_level_id) === Number(selectedClass.school_level_id)
        && row.section === (selectedClass.section || 'general'))
    const classTeacherChoices = teachers.filter(teacher => isEligibleForClass(teacher, classTeacherClass))
    const subjectTeacherChoices = teachers.filter(teacher => isEligibleForClass(teacher, subjectTeacherClass)
        && (teacher.subject_eligibilities ?? []).some(row => Number(row.subject_id) === Number(subjectTeacherForm.data.subject_id)))
    const eligibleSubjects = subjects.filter(subject => !subjectTeacherClass
        || subjectTeacherClass.subjects?.some(item => Number(item.id) === Number(subject.id)))

    return (
        <>
            <Head title="Teacher Assignments" />
            <div className="min-h-screen bg-slate-50">
                <header className="border-b border-slate-200 bg-white">
                    <div className="mx-auto flex max-w-7xl items-center justify-between px-5 py-4">
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">Level Admin workspace</p>
                            <h1 className="mt-1 text-xl font-semibold text-slate-900">{(schoolLevel?.name ?? 'School') + ' · Teacher Assignments'}</h1>
                        </div>
                        <Link href="/level-admin/dashboard" className="btn-secondary">Back to dashboard</Link>
                    </div>
                </header>

                <main className="mx-auto max-w-7xl space-y-5 px-5 py-8">
                    {flash?.success && <div className="whitespace-pre-line rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-800">{flash.success}</div>}
                    {flash?.error && <div className="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">{flash.error}</div>}
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Academic allocation</h2>
                            <p className="page-subtitle">Only teachers eligible for your level and class section are listed. Assignments are stored by academic session and optionally by term.</p>
                        </div>
                        <span className="badge-blue">{session?.name ?? 'No active session'}</span>
                    </div>

                    {!session && <div className="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">There is no active academic session. Set the current session for this module before making assignments.</div>}
                    {!classes.length && <div className="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">No active classes are configured for this level yet. Set up classes and their offered subjects in this module first.</div>}

                    <div className="grid gap-5 lg:grid-cols-2">
                        <section className="card space-y-4 p-6">
                            <div>
                                <h3 className="font-semibold text-slate-900">Appoint a Class Teacher</h3>
                                <p className="mt-1 text-sm text-slate-500">A class can have one active Class Teacher per academic period. The teacher must be eligible for the class's level and section.</p>
                            </div>
                            <form onSubmit={classTeacherSubmit} className="space-y-3">
                                <Field label="Eligible teacher" error={classTeacherForm.errors.teacher_id}>
                                    <select className="input" required value={classTeacherForm.data.teacher_id} onChange={e => classTeacherForm.setData('teacher_id', e.target.value)}>
                                        <option value="">Choose teacher</option>
                                        {classTeacherChoices.map(t => <option key={t.id} value={t.id}>{t.first_name} {t.last_name} · {t.employee_number}</option>)}
                                    </select>
                                </Field>
                                <Field label="Class" error={classTeacherForm.errors.class_id}>
                                    <select className="input" required value={classTeacherForm.data.class_id} onChange={e => classTeacherForm.setData(data => ({ ...data, class_id: e.target.value, teacher_id: '' }))}>
                                        <option value="">Choose class</option>
                                        {classes.map(c => <option key={c.id} value={c.id}>{classLabel(c)}</option>)}
                                    </select>
                                </Field>
                                <label className="flex items-start gap-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
                                    <input type="checkbox" checked={classTeacherForm.data.replace_existing} onChange={e => classTeacherForm.setData('replace_existing', e.target.checked)} />
                                    <span>Replace the current Class Teacher for this class and period (the previous appointment will be retained as inactive history).</span>
                                </label>
                                <Field label="Term" error={classTeacherForm.errors.term_id}>
                                    <select className="input" value={classTeacherForm.data.term_id} onChange={e => classTeacherForm.setData('term_id', e.target.value)}>
                                        <option value="">Whole academic session</option>
                                        {terms.map(term => <option key={term.id} value={term.id}>{term.name}</option>)}
                                    </select>
                                </Field>
                                <button disabled={!session || !classes.length || classTeacherForm.processing} className="btn-primary w-full">{classTeacherForm.processing ? 'Saving…' : 'Appoint Class Teacher'}</button>
                            </form>
                        </section>

                        {subjectTeacherAllocation ? (
                        <section className="card space-y-4 p-6">
                            <div>
                                <h3 className="font-semibold text-slate-900">Assign a Subject Teacher</h3>
                                <p className="mt-1 text-sm text-slate-500">The subject must be offered to the selected class and the teacher must have subject eligibility. Stream-specific allocations stay within that stream.</p>
                            </div>
                            <form onSubmit={subjectTeacherSubmit} className="space-y-3">
                                <Field label="Eligible teacher" error={subjectTeacherForm.errors.teacher_id}>
                                    <select className="input" required value={subjectTeacherForm.data.teacher_id} onChange={e => subjectTeacherForm.setData('teacher_id', e.target.value)}>
                                        <option value="">Choose teacher</option>
                                        {subjectTeacherChoices.map(t => <option key={t.id} value={t.id}>{t.first_name} {t.last_name} · {t.employee_number}</option>)}
                                    </select>
                                </Field>
                                <Field label="Class" error={subjectTeacherForm.errors.class_id}>
                                    <select className="input" required value={subjectTeacherForm.data.class_id} onChange={e => subjectTeacherForm.setData(data => ({ ...data, class_id: e.target.value, stream_id: '', subject_id: '', teacher_id: '' }))}>
                                        <option value="">Choose class</option>
                                        {classes.map(c => <option key={c.id} value={c.id}>{classLabel(c)}</option>)}
                                    </select>
                                </Field>
                                <Field label="Subject" error={subjectTeacherForm.errors.subject_id}>
                                    <select className="input" required value={subjectTeacherForm.data.subject_id} onChange={e => subjectTeacherForm.setData(data => ({ ...data, subject_id: e.target.value, teacher_id: '' }))}>
                                        <option value="">Choose subject</option>
                                        {eligibleSubjects.map(s => <option key={s.id} value={s.id}>{s.name} · {s.code}</option>)}
                                    </select>
                                </Field>
                                <Field label="Stream (optional)" error={subjectTeacherForm.errors.stream_id}>
                                    <select className="input" value={subjectTeacherForm.data.stream_id} onChange={e => subjectTeacherForm.setData('stream_id', e.target.value)}>
                                        <option value="">Whole class</option>
                                        {classStreams.map(stream => <option key={stream.id} value={stream.id}>{stream.name}</option>)}
                                    </select>
                                </Field>
                                <Field label="Term" error={subjectTeacherForm.errors.term_id}>
                                    <select className="input" value={subjectTeacherForm.data.term_id} onChange={e => subjectTeacherForm.setData('term_id', e.target.value)}>
                                        <option value="">Whole academic session</option>
                                        {terms.map(term => <option key={term.id} value={term.id}>{term.name}</option>)}
                                    </select>
                                </Field>
                                <button disabled={!session || !classes.length || subjectTeacherForm.processing} className="btn-primary w-full">{subjectTeacherForm.processing ? 'Saving…' : 'Assign Subject Teacher'}</button>
                            </form>
                        </section>
                        ) : (
                        <section className="card space-y-4 p-6">
                            <div>
                                <h3 className="font-semibold text-slate-900">One class teacher per stream</h3>
                                <p className="mt-1 text-sm text-slate-500">
                                    In {schoolLevel?.name ?? 'this module'} there is no subject-teacher allocation:
                                    the class teacher of a stream teaches <strong>every subject configured for that class</strong>,
                                    and automatically has access to all of them for attendance, lessons and scores.
                                    Configure subjects per class and appoint class teachers per stream in{' '}
                                    {schoolLevel?.code === 'primary'
                                        ? <Link href="/admin/primary" className="font-medium text-blue-700 hover:underline">Primary Management</Link>
                                        : 'module management'}.
                                </p>
                            </div>
                        </section>
                        )}
                    </div>

                    <section className="card p-6">
                        <h3 className="mb-4 font-semibold text-slate-900">Assignments · {session?.name ?? 'current session'}</h3>
                        {assignments.length ? (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead><tr className="border-b text-left text-slate-500"><th className="py-2 pr-4">Class</th><th className="py-2 pr-4">Teacher</th><th className="py-2 pr-4">Assignment</th><th className="py-2 pr-4">Stream</th><th className="py-2 pr-4">Period</th><th className="py-2 pr-4">Status</th><th className="py-2">Action</th></tr></thead>
                                    <tbody>
                                        {assignments.map(item => <tr key={item.id} className="border-b last:border-0">
                                            <td className="py-3 pr-4">{item.school_class?.name}{item.school_class?.section && item.school_class.section !== 'general' ? ' · ' + item.school_class.section : ''}</td>
                                            <td className="py-3 pr-4">{item.teacher?.first_name} {item.teacher?.last_name}</td>
                                            <td className="py-3 pr-4">{item.assignment_type === 'class_teacher' ? 'Class Teacher' : item.subject?.name}</td>
                                            <td className="py-3 pr-4">{item.stream?.name ?? 'Whole class'}</td>
                                            <td className="py-3 pr-4">{item.term?.name ?? 'Full session'}</td>
                                            <td className="py-3 pr-4">{item.is_active ? 'Active' : 'Ended'}</td>
                                            <td className="py-3">{item.is_active && <button type="button" className="text-xs font-medium text-red-700 hover:text-red-900" onClick={() => { if (window.confirm('End this assignment now? The record will remain in academic history.')) router.delete('/level-admin/teachers/assignments/' + item.id) }}>End assignment</button>}</td>
                                        </tr>)}
                                    </tbody>
                                </table>
                            </div>
                        ) : <p className="text-sm text-slate-500">No session assignments recorded for this level yet.</p>}
                    </section>
                    <section className="card p-6">
                        <h3 className="mb-4 font-semibold text-slate-900">Previous session history</h3>
                        <p className="mb-4 text-sm text-slate-500">Past allocations are retained for reference and are not editable from the current-session workspace.</p>
                        {history.length ? (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead><tr className="border-b text-left text-slate-500"><th className="py-2 pr-4">Session</th><th className="py-2 pr-4">Class</th><th className="py-2 pr-4">Teacher</th><th className="py-2 pr-4">Assignment</th><th className="py-2 pr-4">Term</th><th className="py-2">Record</th></tr></thead>
                                    <tbody>
                                        {history.map(item => <tr key={item.id} className="border-b last:border-0">
                                            <td className="py-3 pr-4">{item.academic_session?.name}</td>
                                            <td className="py-3 pr-4">{item.school_class?.name}{item.school_class?.section && item.school_class.section !== 'general' ? ' · ' + item.school_class.section : ''}</td>
                                            <td className="py-3 pr-4">{item.teacher?.first_name} {item.teacher?.last_name}</td>
                                            <td className="py-3 pr-4">{item.assignment_type === 'class_teacher' ? 'Class Teacher' : item.subject?.name}</td>
                                            <td className="py-3 pr-4">{item.term?.name ?? 'Full session'}</td>
                                            <td className="py-3">{item.is_active ? 'Active record' : 'Ended'}</td>
                                        </tr>)}
                                    </tbody>
                                </table>
                            </div>
                        ) : <p className="text-sm text-slate-500">No previous session assignments have been recorded for this level.</p>}
                    </section>

                </main>
            </div>
        </>
    )
}
