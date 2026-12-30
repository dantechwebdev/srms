import { Head, Link, router, usePage } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../../components/layout/AdminLayout'

const label = s => (s ?? 'draft').replaceAll('_', ' ')

/**
 * Admin Reporting Management Centre: active template, pipeline progress
 * with filters, confirmed bulk actions (same Ops pipeline endpoints —
 * no duplicate logic), generation/publication history, exports and
 * photo approvals.
 */
export default function ReportingCentre({
    module, active_template, capabilities = {}, preparations = [],
    counts = {}, filters = {}, issues = [], events = [],
    photo_requests = [], photo_approval_required = false,
}) {
    const { errors, flash } = usePage().props
    const [selected, setSelected] = useState([])
    const [search, setSearch] = useState(filters.search ?? '')
    const [status, setStatus] = useState(filters.status ?? '')
    const [reason, setReason] = useState('')

    const applyFilters = () => router.get('/admin/report-studio/centre',
        { status: status || undefined, search: search || undefined },
        { preserveScroll: true })
    const toggle = id => setSelected(s => s.includes(id) ? s.filter(x => x !== id) : [...s, id])
    const bulk = action => {
        if (!selected.length) return
        if (!window.confirm(`Confirm bulk action "${action}" for ${selected.length} class report(s)?`)) return
        router.post('/admin/ops/pipeline/bulk',
            { action, ids: selected, reason: reason || undefined },
            { preserveScroll: true, onSuccess: () => setSelected([]) })
    }
    const exportUrl = (kind, p) =>
        `/admin/report-studio/export/${kind}?exam_session_id=${p.exam_session_id}&class_id=${p.class_id}` +
        (p.stream_id ? `&stream_id=${p.stream_id}` : '')

    return (
        <>
            <Head title="Reporting Management Centre" />
            <AdminLayout title="Reporting Management Centre">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <p className="eyebrow">{module.name} module</p>
                            <h2 className="page-title">Reporting Management Centre</h2>
                            <p className="page-subtitle">
                                Active template, class reporting progress, approvals, publication
                                history and exports. Pipeline actions are the same Ops queue actions.
                            </p>
                        </div>
                        <Link href="/admin/report-studio" className="btn-secondary">Open Studio</Link>
                    </div>

                    {flash?.success && <div role="status" className="px-4 py-3 bg-green-50 border border-green-200 rounded-lg text-sm text-green-800">{flash.success}</div>}
                    {Object.values(errors ?? {}).length > 0 && (
                        <div role="alert" className="px-4 py-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-800">
                            {Object.values(errors).join(' ')}
                        </div>
                    )}

                    <section className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                        <div className="panel px-5 py-4">
                            <p className="text-xs text-slate-500">Active template</p>
                            <p className="font-semibold">{active_template?.name} v{active_template?.version}</p>
                            <p className="text-xs text-slate-500 capitalize">{active_template?.tier} · {active_template?.status}</p>
                        </div>
                        {[['Incomplete', counts.incomplete], ['Pending review', counts.pending],
                          ['Approved / stamped', counts.approved], ['Published', counts.published]].map(([name, value]) => (
                            <div key={name} className="panel px-5 py-4">
                                <p className="text-xs text-slate-500">{name}</p>
                                <p className="text-2xl font-bold">{value ?? 0}</p>
                            </div>
                        ))}
                    </section>

                    <section className="panel px-5 py-5 space-y-4">
                        <div className="flex flex-wrap gap-2 items-end">
                            <label className="text-sm">Status
                                <select className="input mt-1" value={status} onChange={e => setStatus(e.target.value)}>
                                    <option value="">All stages</option>
                                    {['draft', 'subject_in_progress', 'subject_submitted', 'class_reporting_in_progress',
                                      'class_submitted', 'admin_review', 'returned_for_correction', 'approved',
                                      'stamped', 'published', 'archived'].map(s =>
                                        <option key={s} value={s}>{label(s)}</option>)}
                                </select></label>
                            <label className="text-sm">Search class
                                <input className="input mt-1" value={search} onChange={e => setSearch(e.target.value)} /></label>
                            <button className="btn-secondary" onClick={applyFilters}>Filter</button>
                            <label className="text-sm flex-1 min-w-48">Return reason (bulk return)
                                <input className="input mt-1 w-full" value={reason} onChange={e => setReason(e.target.value)} /></label>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {['review', 'approve', 'return', 'stamp', 'publish', 'archive'].map(action => (
                                <button key={action} className="btn-secondary capitalize"
                                    disabled={!selected.length} onClick={() => bulk(action)}>
                                    Bulk {action} ({selected.length})
                                </button>
                            ))}
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead><tr className="text-left text-slate-500">
                                    <th className="py-2 pr-2">Select</th><th>Class</th><th>Exam session</th>
                                    <th>Class teacher</th><th>Stage</th><th>Submitted</th><th>Actions</th>
                                </tr></thead>
                                <tbody>
                                    {preparations.map(p => (
                                        <tr key={p.id} className="border-t border-slate-100">
                                            <td className="py-2 pr-2">
                                                <input type="checkbox" aria-label={`Select ${p.class_name}`}
                                                    checked={selected.includes(p.id)} onChange={() => toggle(p.id)} />
                                            </td>
                                            <td>{p.class_name}{p.stream_name ? ` ${p.stream_name}` : ''}</td>
                                            <td>{p.exam_session}</td>
                                            <td>{p.teacher ?? '—'}</td>
                                            <td><span className="badge-blue capitalize">{label(p.pipeline_status)}</span>
                                                {p.return_reason && <span className="block text-xs text-red-600">{p.return_reason}</span>}</td>
                                            <td>{p.submitted_at ?? '—'}</td>
                                            <td className="whitespace-nowrap">
                                                <button className="btn-secondary px-2 py-1 mr-1"
                                                    onClick={() => {
                                                        if (window.confirm('Generate report cards for this class with the active template?')) {
                                                            router.post('/admin/report-studio/generate-class', {
                                                                exam_session_id: p.exam_session_id, class_id: p.class_id,
                                                                stream_id: p.stream_id, confirm: true,
                                                            }, { preserveScroll: true })
                                                        }
                                                    }}>Generate</button>
                                                <a className="btn-secondary px-2 py-1 mr-1" href={exportUrl('zip', p)}>ZIP</a>
                                                <a className="btn-secondary px-2 py-1" href={exportUrl('combined-pdf', p)}>Combined PDF</a>
                                            </td>
                                        </tr>
                                    ))}
                                    {!preparations.length && (
                                        <tr><td colSpan={7} className="py-4 text-slate-500">No class reporting units match.</td></tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </section>

                    {!!photo_requests.length && (
                        <section className="panel px-5 py-5">
                            <h3 className="panel-title">Photo approvals</h3>
                            <p className="panel-sub">Learner photo updates awaiting approval. Issued reports keep their frozen photo.</p>
                            <ul className="mt-3 space-y-2 text-sm">
                                {photo_requests.map(r => (
                                    <li key={r.id} className="flex flex-wrap items-center gap-2">
                                        <span className="font-medium">{r.student}</span>
                                        <span className="text-slate-400">{r.created_at}</span>
                                        <button className="btn-primary px-3 py-1" onClick={() =>
                                            router.post(`/admin/report-studio/photo-requests/${r.id}/decide`,
                                                { approve: true }, { preserveScroll: true })}>Approve</button>
                                        <button className="btn-secondary px-3 py-1" onClick={() =>
                                            router.post(`/admin/report-studio/photo-requests/${r.id}/decide`,
                                                { approve: false }, { preserveScroll: true })}>Reject</button>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}
                    <p className="text-xs text-slate-400">
                        Photo approval is currently {photo_approval_required ? 'required' : 'not required'} for learner uploads
                        (Settings → Report Cards).
                    </p>

                    <div className="grid gap-4 lg:grid-cols-2">
                        <section className="panel px-5 py-5">
                            <h3 className="panel-title">Generation & publication history</h3>
                            <ul className="mt-3 space-y-2 text-sm">
                                {issues.map(i => (
                                    <li key={i.id} className="border-b border-slate-100 pb-2">
                                        <span className="font-medium">{i.student ?? `Card #${i.report_card_id}`}</span>
                                        <span className="badge-gray ml-2 capitalize">{i.status}</span>
                                        <span className="block text-xs text-slate-500">
                                            {i.academic_session} {i.term_name} · template v{i.template_version} · {i.issued_at}
                                            {i.correction_reason ? ` · Correction: ${i.correction_reason}` : ''}
                                        </span>
                                    </li>
                                ))}
                                {!issues.length && <li className="text-slate-500">Nothing published yet.</li>}
                            </ul>
                        </section>
                        <section className="panel px-5 py-5">
                            <h3 className="panel-title">Studio audit trail</h3>
                            <ul className="mt-3 space-y-2 text-sm">
                                {events.map(e => (
                                    <li key={e.id} className="border-b border-slate-100 pb-2">
                                        <span className="font-medium">{label(e.action)}</span>
                                        <span className="block text-xs text-slate-500">
                                            {e.subject_type} #{e.subject_id} · {e.created_at}
                                        </span>
                                    </li>
                                ))}
                                {!events.length && <li className="text-slate-500">No studio activity yet.</li>}
                            </ul>
                        </section>
                    </div>
                </div>
            </AdminLayout>
        </>
    )
}
