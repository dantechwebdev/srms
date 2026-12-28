import { Head, Link, router, useForm, usePage } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { Alert, Field, Select } from '../../components/ui'

const ENTITIES = [
    { key: 'students', label: 'Learners', blurb: 'Enrol many learners at once, with class placement and guardian contacts. Admission numbers are generated unless you supply your own.' },
    { key: 'teachers', label: 'Teachers', blurb: 'Add many teachers at once. Each gets a portal login; temporary passwords are shown once after import.' },
    { key: 'results', label: 'Results', blurb: 'Import scores for one exam session by admission number and subject code. Existing scores for the same learner + subject are updated.' },
]

export default function Import({ entity: initialEntity, columns, max_rows, exam_sessions, preview, result }) {
    const { errors: pageErrors, module: levelModule } = usePage().props
    const learners = levelModule?.learner_label_plural ?? 'Learners'
    const learnerTermPlural = levelModule?.learner_term_plural ?? 'learners'
    const [entity, setEntity] = useState(preview?.entity ?? result?.entity ?? initialEntity ?? 'students')
    const [examSessionId, setExamSessionId] = useState(preview?.exam_session_id ?? '')
    const [confirming, setConfirming] = useState(false)

    const form = useForm({ entity, exam_session_id: '', file: null })

    const switchEntity = (key) => {
        setEntity(key)
        form.setData('entity', key)
        router.get('/admin/import', { entity: key }, { preserveState: false })
    }

    const submitPreview = (e) => {
        e.preventDefault()
        form.transform((data) => ({
            ...data,
            entity,
            exam_session_id: entity === 'results' ? examSessionId : '',
        }))
        form.post('/admin/import/preview', { forceFormData: true })
    }

    const confirmImport = () => {
        setConfirming(true)
        router.post('/admin/import/confirm', {
            entity: preview.entity,
            exam_session_id: preview.exam_session_id,
            rows: preview.rows,
        }, { onFinish: () => setConfirming(false) })
    }

    const active = ENTITIES.find((e) => e.key === entity)

    return (
        <>
            <Head title="Bulk Import" />
            <AdminLayout title="Bulk Import">
                <div className="space-y-6 max-w-4xl">
                    <div className="flex flex-wrap gap-2" role="tablist" aria-label="Import type">
                        {ENTITIES.map((e) => (
                            <button key={e.key} role="tab" aria-selected={entity === e.key}
                                onClick={() => switchEntity(e.key)}
                                className={entity === e.key ? 'btn-primary text-sm' : 'btn-secondary text-sm'}>
                                {e.key === 'students' ? learners : e.label}
                            </button>
                        ))}
                    </div>

                    {result && (
                        <div className="card p-5 space-y-3">
                            <h3 className="font-semibold text-slate-800">Import complete</h3>
                            <p className="text-sm text-slate-600">
                                <strong className="text-green-700">{result.imported} imported</strong>
                                {result.skipped > 0 && <> · <strong className="text-red-700">{result.skipped} row(s) skipped</strong> (see errors below)</>}
                                {' '}of {result.imported + result.skipped} rows.
                            </p>
                            {result.credentials?.length > 0 && (
                                <div>
                                    <Alert type="warning">
                                        Teacher logins below are shown <strong>once</strong>. Copy them now and give each teacher theirs — they will be asked to change the password at first login.
                                    </Alert>
                                    <div className="table-wrapper mt-3">
                                        <table className="table">
                                            <thead><tr><th>Teacher</th><th>Login ID</th><th>Temporary password</th></tr></thead>
                                            <tbody>
                                                {result.credentials.map((c) => (
                                                    <tr key={c.login_id}>
                                                        <td>{c.name}</td>
                                                        <td className="font-mono">{c.login_id}</td>
                                                        <td className="font-mono">{c.temporary_password}</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            )}
                            {result.errors?.length > 0 && <ErrorTable errors={result.errors} />}
                            <div className="flex gap-2">
                                <Link href={`/admin/${result.entity === 'results' ? 'results' : result.entity}`} className="btn-primary text-sm">
                                    View {result.entity === 'students' ? learnerTermPlural : result.entity}
                                </Link>
                                <Link href="/admin/setup" className="btn-secondary text-sm">Back to setup checklist</Link>
                            </div>
                        </div>
                    )}

                    {!result && (
                        <div className="card p-5 space-y-4">
                            <div>
                                <h3 className="font-semibold text-slate-800">Import {active.label.toLowerCase()} from CSV</h3>
                                <p className="text-sm text-slate-500 mt-1">{active.blurb}</p>
                                <p className="text-sm text-slate-500 mt-1">
                                    Up to {max_rows.toLocaleString()} rows per file. Nothing is saved until you review the preview and confirm.
                                </p>
                            </div>

                            <ol className="text-sm text-slate-600 space-y-1 list-decimal list-inside">
                                <li>
                                    <a href={`/admin/import/template/${entity}`} className="text-blue-700 hover:underline font-medium">
                                        Download the {entity === 'students' ? learnerTermPlural : entity} CSV template
                                    </a>{' '}and fill it in (Excel or Google Sheets, saved as CSV).
                                </li>
                                <li>Upload it below to preview — errors are listed per row so you can fix the file.</li>
                                <li>Confirm to import the valid rows. Invalid rows are skipped, never half-imported.</li>
                            </ol>

                            <p className="text-xs text-slate-400 font-mono break-words">
                                Columns: {columns[entity].join(', ')}
                            </p>

                            <form onSubmit={submitPreview} className="space-y-4">
                                {entity === 'results' && (
                                    <Field label="Exam session" required error={pageErrors?.exam_session_id}>
                                        <Select value={examSessionId} onChange={(e) => setExamSessionId(e.target.value)} required>
                                            <option value="">Choose the exam session these scores belong to…</option>
                                            {exam_sessions.map((s) => (
                                                <option key={s.id} value={s.id} disabled={s.is_published}>
                                                    {s.name}{s.class_name ? ` — ${s.class_name}` : ''}{s.is_published ? ' (published, locked)' : ''}
                                                </option>
                                            ))}
                                        </Select>
                                        {exam_sessions.length === 0 && (
                                            <p className="text-sm text-slate-500 mt-1">
                                                No exam sessions yet. <Link href="/admin/results/sessions/create" className="text-blue-700 hover:underline">Create one first</Link>.
                                            </p>
                                        )}
                                    </Field>
                                )}

                                <Field label="CSV file" required error={form.errors.file || pageErrors?.file}>
                                    <input
                                        type="file"
                                        accept=".csv,.txt,text/csv"
                                        className="block w-full text-sm text-slate-600 file:btn-secondary file:mr-3"
                                        onChange={(e) => form.setData('file', e.target.files[0] ?? null)}
                                        required
                                    />
                                </Field>

                                <button type="submit" className="btn-primary text-sm" disabled={form.processing || !form.data.file}>
                                    {form.processing ? 'Checking file…' : 'Preview import'}
                                </button>
                            </form>
                        </div>
                    )}

                    {preview && !result && (
                        <div className="card p-5 space-y-4">
                            <h3 className="font-semibold text-slate-800">Preview — nothing saved yet</h3>
                            <p className="text-sm text-slate-600">
                                {preview.total} row(s):{' '}
                                <strong className="text-green-700">{preview.valid_count} ready to import</strong>
                                {preview.error_count > 0 && <> · <strong className="text-red-700">{preview.error_count} with errors</strong> (will be skipped)</>}
                            </p>

                            {preview.valid_rows.length > 0 && (
                                <div className="table-wrapper max-h-72 overflow-y-auto">
                                    <table className="table">
                                        <thead><tr><th>Row</th><th>Will import</th></tr></thead>
                                        <tbody>
                                            {preview.valid_rows.map((r) => (
                                                <tr key={r.row}><td>{r.row}</td><td>{r.label}</td></tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}

                            {preview.errors.length > 0 && <ErrorTable errors={preview.errors} />}

                            <div className="flex flex-wrap gap-2">
                                <button onClick={confirmImport} className="btn-primary text-sm"
                                    disabled={confirming || preview.valid_count === 0}>
                                    {confirming ? 'Importing…' : `Import ${preview.valid_count} valid row(s)`}
                                </button>
                                <Link href={`/admin/import?entity=${preview.entity}`} className="btn-secondary text-sm">
                                    Cancel / upload a fixed file
                                </Link>
                            </div>
                        </div>
                    )}
                </div>
            </AdminLayout>
        </>
    )
}

function ErrorTable({ errors }) {
    return (
        <div className="table-wrapper max-h-72 overflow-y-auto">
            <table className="table">
                <thead><tr><th>Row</th><th>Field</th><th>Problem</th></tr></thead>
                <tbody>
                    {errors.map((e, i) => (
                        <tr key={i}>
                            <td>{e.row === 0 ? '—' : e.row}</td>
                            <td className="font-mono text-xs">{e.field}</td>
                            <td>{e.message}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    )
}
