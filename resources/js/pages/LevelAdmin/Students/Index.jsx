import { Head, Link, useForm, usePage } from '@inertiajs/react'
import { useLearnerTerms } from '../../../hooks/useLabels'

function StudentRow({ student, classes, streams }) {
    const { term: learnerTerm } = useLearnerTerms()
    const placement = useForm({
        class_id: student.class_id ? String(student.class_id) : '',
        stream_id: student.stream_id ? String(student.stream_id) : '',
        reason: '',
    })
    const account = useForm({})

    const selectedClass = classes.find((item) => String(item.id) === String(placement.data.class_id))
    const availableStreams = streams.filter((stream) => String(stream.class_id) === String(placement.data.class_id))
    const changed = String(student.class_id ?? '') !== String(placement.data.class_id)
        || String(student.stream_id ?? '') !== String(placement.data.stream_id)

    const savePlacement = (e) => {
        e.preventDefault()
        placement.put(`/level-admin/students/${student.id}/class`, {
            onSuccess: () => placement.setData('reason', ''),
        })
    }

    const issueAccount = () => {
        account.post(`/level-admin/students/${student.id}/portal-account`)
    }

    return (
        <tr>
            <td className="align-top">
                <p className="font-medium text-slate-900">{student.full_name}</p>
                <p className="text-xs text-slate-500">{student.admission_number}</p>
                <p className="mt-1 text-xs text-slate-500 capitalize">{student.status}</p>
            </td>
            <td className="align-top min-w-64">
                <form onSubmit={savePlacement} className="space-y-2">
                    <select
                        className="input"
                        value={placement.data.class_id}
                        onChange={(e) => {
                            placement.setData('class_id', e.target.value)
                            placement.setData('stream_id', '')
                        }}
                    >
                        <option value="">Choose class</option>
                        {classes.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}{item.section === 'junior' ? ' · Junior' : item.section === 'senior' ? ' · Senior' : ''}
                            </option>
                        ))}
                    </select>
                    {placement.errors.class_id && <p className="form-error">{placement.errors.class_id}</p>}

                    <select
                        className="input"
                        value={placement.data.stream_id}
                        onChange={(e) => placement.setData('stream_id', e.target.value)}
                        disabled={!selectedClass || availableStreams.length === 0}
                    >
                        <option value="">No stream</option>
                        {availableStreams.map((stream) => (
                            <option key={stream.id} value={stream.id}>{stream.name}</option>
                        ))}
                    </select>
                    {placement.errors.stream_id && <p className="form-error">{placement.errors.stream_id}</p>}

                    {changed && (
                        <input
                            className="input"
                            value={placement.data.reason}
                            onChange={(e) => placement.setData('reason', e.target.value)}
                            placeholder="Reason for placement change"
                        />
                    )}
                    {placement.errors.reason && <p className="form-error">{placement.errors.reason}</p>}

                    <button type="submit" className="btn-secondary" disabled={placement.processing || !placement.data.class_id}>
                        {placement.processing ? 'Saving…' : changed ? 'Save placement' : 'Update placement'}
                    </button>
                    {placement.errors.general && <p className="form-error">{placement.errors.general}</p>}
                </form>
            </td>
            <td className="align-top">
                {student.user ? (
                    <div className="space-y-1 text-xs">
                        <p className="font-medium text-slate-800">{student.user.login_id}</p>
                        <p className={student.user.is_active ? 'text-green-700' : 'text-red-700'}>
                            {student.user.is_active ? 'Portal active' : 'Portal disabled'}
                        </p>
                        <p className="text-slate-500">
                            Recovery: {student.user.recovery_method ? `${student.user.recovery_method} · ${student.user.recovery_contact ?? 'No contact'}` : 'Not configured'}
                        </p>
                        <p className="text-slate-500">{student.user.recovery_verified_at ? 'Verified' : 'Unverified'}</p>
                    </div>
                ) : (
                    <div className="space-y-2">
                        <p className="text-xs text-slate-500">No portal account</p>
                        <button
                            type="button"
                            className="btn-primary"
                            disabled={!student.class_id || account.processing}
                            onClick={issueAccount}
                        >
                            {account.processing ? 'Issuing…' : `Issue ${learnerTerm} login`}
                        </button>
                        {account.errors.general && <p className="form-error">{account.errors.general}</p>}
                    </div>
                )}
            </td>
        </tr>
    )
}

export default function LevelAdminStudentsIndex({ students, classes = [], streams = [], currentSession, schoolLevel }) {
    const { flash, errors: pageErrors, module: levelModule } = usePage().props
    const learner = levelModule?.learner_label ?? 'Learner'
    const learners = levelModule?.learner_label_plural ?? 'Learners'
    const learnerTermPlural = levelModule?.learner_term_plural ?? 'learners'

    return (
        <>
            <Head title={`${schoolLevel?.name ?? 'Level'} ${learners}`} />
            <div className="min-h-screen bg-slate-50">
                <header className="border-b border-slate-200 bg-white">
                    <div className="mx-auto flex max-w-7xl items-center justify-between px-5 py-4">
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">Level Admin workspace</p>
                            <h1 className="mt-1 text-xl font-semibold text-slate-900">{schoolLevel?.name} · {learners}</h1>
                        </div>
                        <Link href="/level-admin/dashboard" className="btn-secondary">Back to dashboard</Link>
                    </div>
                </header>

                <main className="mx-auto max-w-7xl space-y-5 px-5 py-8">
                    {flash?.success && (
                        <div className="whitespace-pre-line rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-800">
                            {flash.success}
                        </div>
                    )}
                    {pageErrors?.general && (
                        <div className="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                            {pageErrors.general}
                        </div>
                    )}

                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 className="text-2xl font-semibold text-slate-900">{learner} placement and access</h2>
                            <p className="mt-1 text-sm text-slate-500">
                                Assign {learnerTermPlural} within your module, then issue their portal credentials.
                            </p>
                        </div>
                        <p className="text-sm text-slate-500">
                            {currentSession?.name ?? 'No current academic session'}
                        </p>
                    </div>

                    {!currentSession && (
                        <div className="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                            Set a current academic session for this module before class placements can be saved.
                        </div>
                    )}

                    <div className="card overflow-hidden">
                        <div className="table-wrapper">
                            <table className="table min-w-[900px]">
                                <thead>
                                    <tr>
                                        <th>{learner}</th>
                                        <th>Class placement</th>
                                        <th>Portal access</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {students.data.length === 0 ? (
                                        <tr><td colSpan="3" className="py-10 text-center text-sm text-slate-500">No {learnerTermPlural} are allocated to this module yet.</td></tr>
                                    ) : students.data.map((student) => (
                                        <StudentRow key={student.id} student={student} classes={classes} streams={streams} />
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </main>
            </div>
        </>
    )
}
