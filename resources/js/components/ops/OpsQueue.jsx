import { router, useForm } from '@inertiajs/react'
import { useState } from 'react'

function ReturnForm({ url, label, data = {} }) {
    const [reason, setReason] = useState('')
    const { processing } = useForm({})
    return (
        <form className="flex flex-wrap gap-2 mt-2" onSubmit={e => {
            e.preventDefault()
            router.post(url, { ...data, reason }, { preserveScroll: true })
        }}>
            <input className="input flex-1 min-w-48 text-sm" placeholder="Reason for return (required)"
                value={reason} onChange={e => setReason(e.target.value)} required />
            <button type="submit" disabled={processing} className="btn-secondary text-sm">{label}</button>
        </form>
    )
}

/**
 * Review queue for the module administrator
 * (/level-admin/ops). `base_url` comes from the server; the server
 * re-checks level scope on every decision.
 */
function ApprovePreparation({ baseUrl, preparation }) {
    const [adminRemark, setAdminRemark] = useState('')
    const [progression, setProgression] = useState('')
    return (
        <form className="flex flex-wrap gap-2 mt-2" onSubmit={e => {
            e.preventDefault()
            router.post(`${baseUrl}/preparations/${preparation.id}/approve`,
                { admin_remark: adminRemark, progression }, { preserveScroll: true })
        }}>
            <input className="input flex-1 min-w-48 text-sm" placeholder="Head teacher remark (report card)"
                value={adminRemark} onChange={e => setAdminRemark(e.target.value)} />
            <input className="input flex-1 min-w-40 text-sm" placeholder="Progression e.g. Promoted to Nursery 2"
                value={progression} onChange={e => setProgression(e.target.value)} />
            <button className="btn-primary text-sm">Approve preparation</button>
        </form>
    )
}

const pipelineActions = {
    class_submitted: [['review', 'Start admin review'], ['approve', 'Approve'], ['return', 'Return']],
    admin_review: [['approve', 'Approve'], ['return', 'Return']],
    approved: [['stamp', 'Stamp']],
    stamped: [['publish', 'Publish']],
    published: [['archive', 'Archive']],
    returned_for_correction: [],
}

export default function OpsQueue({ corrections = [], issues = [], submissions = [], preparations = [], pipeline = [], reporting_config = {}, base_url }) {
    const decide = (url, data) => router.post(url, data, { preserveScroll: true })
    const [selected, setSelected] = useState([])
    const [bulkReason, setBulkReason] = useState('')
    const [config, setConfig] = useState({ type: 'suggestion', kind: 'subject', domain: 'behavioural', text: '', name: '', label: '', value: '' })
    const toggle = id => setSelected(selected.includes(id) ? selected.filter(x => x !== id) : [...selected, id])
    const bulk = action => decide(`${base_url}/pipeline/bulk`, { action, ids: selected, reason: bulkReason })

    return (
        <div className="space-y-5">
            <section className="card p-5">
                <h3 className="font-semibold text-slate-800 mb-3">Attendance correction requests ({corrections.length})</h3>
                {!corrections.length && <p className="text-sm text-slate-500">No pending corrections. Original register entries stay unchanged until approved here.</p>}
                <div className="space-y-3">
                    {corrections.map(c => (
                        <div key={c.id} className="border border-slate-200 rounded-lg p-3 text-sm">
                            <p className="font-medium text-slate-800">{c.student} · {c.class_name} · {c.date}</p>
                            <p className="text-slate-600 mt-1">
                                {c.original_status} → <strong>{c.new_status}</strong> · requested by {c.requested_by ?? 'teacher'}
                            </p>
                            <p className="text-slate-500 mt-1">Reason: {c.reason}</p>
                            <div className="flex gap-2 mt-2">
                                <button className="btn-primary text-sm" onClick={() => decide(`${base_url}/corrections/${c.id}/decide`, { approve: true })}>Approve &amp; apply</button>
                                <button className="btn-secondary text-sm" onClick={() => decide(`${base_url}/corrections/${c.id}/decide`, { approve: false })}>Reject</button>
                            </div>
                        </div>
                    ))}
                </div>
            </section>

            <section className="card p-5">
                <h3 className="font-semibold text-slate-800 mb-3">Class issues from class teachers ({issues.length})</h3>
                {!issues.length && <p className="text-sm text-slate-500">No open issues.</p>}
                <div className="space-y-3">
                    {issues.map(i => (
                        <div key={i.id} className="border border-slate-200 rounded-lg p-3 text-sm">
                            <p className="font-medium text-slate-800">{i.title} <span className="badge-blue text-xs ml-1">{i.status}</span></p>
                            <p className="text-slate-600 mt-1">{i.class_name} · {i.category} · raised by {i.teacher}</p>
                            <p className="text-slate-500 mt-1">{i.description}</p>
                            <div className="flex gap-2 mt-2">
                                {i.status === 'open' && (
                                    <button className="btn-secondary text-sm" onClick={() => decide(`${base_url}/issues/${i.id}/decide`, { status: 'acknowledged' })}>Acknowledge</button>
                                )}
                                <button className="btn-primary text-sm" onClick={() => decide(`${base_url}/issues/${i.id}/decide`, { status: 'resolved' })}>Resolve</button>
                            </div>
                        </div>
                    ))}
                </div>
            </section>

            <section className="card p-5">
                <h3 className="font-semibold text-slate-800 mb-3">Submitted marks awaiting review ({submissions.length})</h3>
                {!submissions.length && <p className="text-sm text-slate-500">No submitted mark sets. Submitted marks are locked for the teacher until returned.</p>}
                <div className="space-y-3">
                    {submissions.map(s => (
                        <div key={s.id} className="border border-slate-200 rounded-lg p-3 text-sm">
                            <p className="font-medium text-slate-800">{s.subject_name} · {s.class_name}{s.stream_name ? ` · ${s.stream_name}` : ''}</p>
                            <p className="text-slate-600 mt-1">{s.exam_session} · max mark {s.max_mark} · submitted by {s.teacher ?? 'teacher'}{s.submitted_at ? ` · ${s.submitted_at}` : ''}</p>
                            <div className="mt-2 flex flex-wrap gap-2">
                                <button className="btn-primary text-sm" onClick={() => decide(`${base_url}/submissions/${s.id}/approve`, {})}>Approve marks</button>
                            </div>
                            <ReturnForm url={`${base_url}/submissions/${s.id}/return`} label="Return for correction" />
                        </div>
                    ))}
                </div>
            </section>

            <section className="card p-5">
                <h3 className="font-semibold text-slate-800 mb-1">Report pipeline — review, approve, stamp, publish ({pipeline.length})</h3>
                <p className="text-xs mb-2"><a className="panel-link" href="/admin/report-studio/centre">Open Reporting Management Centre</a>
                {' · '}<a className="panel-link" href="/admin/report-studio">Report Card Studio</a></p>
                <p className="text-xs text-slate-500 mb-3">
                    Draft → subject submitted → class submitted → admin review → approved → stamped → published → archived.
                    Bulk actions report processed, skipped and failed items with reasons.
                </p>
                {!pipeline.length && <p className="text-sm text-slate-500">No class reports in admin stages.</p>}
                {pipeline.length > 0 && (
                    <div className="mb-3 flex flex-wrap gap-2">
                        <input className="input flex-1 min-w-48 text-sm" placeholder="Reason (required for bulk return)"
                            value={bulkReason} onChange={e => setBulkReason(e.target.value)} />
                        {['review', 'approve', 'return', 'stamp', 'publish', 'archive'].map(action => (
                            <button key={action} className="btn-secondary text-sm capitalize"
                                disabled={!selected.length} onClick={() => bulk(action)}>
                                Bulk {action} ({selected.length})
                            </button>
                        ))}
                    </div>
                )}
                <div className="space-y-3">
                    {pipeline.map(p => (
                        <div key={p.id} className="border border-slate-200 rounded-lg p-3 text-sm">
                            <label className="flex flex-wrap items-center gap-2">
                                <input type="checkbox" checked={selected.includes(p.id)} onChange={() => toggle(p.id)}
                                    aria-label={`Select ${p.class_name} report`} />
                                <span className="font-medium text-slate-800">
                                    {p.class_name}{p.stream_name ? ` · ${p.stream_name}` : ''} · {p.exam_session}
                                </span>
                                <span className="badge-blue text-xs capitalize">{p.pipeline_status.replaceAll('_', ' ')}</span>
                            </label>
                            <p className="text-slate-600 mt-1">Class teacher {p.teacher ?? '—'}{p.submitted_at ? ` · submitted ${p.submitted_at}` : ''}</p>
                            {p.return_reason && <p className="text-amber-700 mt-1">Return reason: {p.return_reason}</p>}
                            <div className="mt-2 flex flex-wrap gap-2">
                                {(pipelineActions[p.pipeline_status] ?? []).filter(([a]) => a !== 'return').map(([action, label]) => (
                                    <button key={action} className="btn-primary text-sm"
                                        onClick={() => decide(`${base_url}/pipeline/${p.id}/transition`, {
                                            to: { review: 'admin_review', approve: 'approved', stamp: 'stamped', publish: 'published', archive: 'archived' }[action],
                                        })}>{label}</button>
                                ))}
                            </div>
                            {(pipelineActions[p.pipeline_status] ?? []).some(([a]) => a === 'return') && (
                                <ReturnForm url={`${base_url}/pipeline/${p.id}/transition`} label="Return for correction"
                                    data={{ to: 'returned_for_correction' }} />
                            )}
                        </div>
                    ))}
                </div>
                <form className="mt-5 border-t border-slate-100 pt-4" onSubmit={e => {
                    e.preventDefault()
                    decide(`${base_url}/reporting-config`, config)
                }}>
                    <h4 className="font-medium text-slate-800 text-sm mb-2">Reporting configuration (your module)</h4>
                    <p className="text-xs text-slate-500 mb-2">
                        {(reporting_config.suggestions ?? []).length} remark suggestions ·{' '}
                        {(reporting_config.categories ?? []).length} behavioural/psychomotor categories ·{' '}
                        {(reporting_config.rating_options ?? []).length} rating options configured.
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <select className="input text-sm" value={config.type}
                            onChange={e => setConfig({ ...config, type: e.target.value })} aria-label="Configuration type">
                            <option value="suggestion">Remark suggestion</option>
                            <option value="category">Behavioural category</option>
                            <option value="option">Rating option</option>
                        </select>
                        {config.type === 'suggestion' && (<>
                            <select className="input text-sm" value={config.kind}
                                onChange={e => setConfig({ ...config, kind: e.target.value })} aria-label="Remark kind">
                                <option value="subject">Subject remark</option>
                                <option value="general">General remark</option>
                            </select>
                            <input className="input flex-1 min-w-56 text-sm" placeholder="Suggestion text" required
                                value={config.text} onChange={e => setConfig({ ...config, text: e.target.value })} />
                        </>)}
                        {config.type !== 'suggestion' && (
                            <select className="input text-sm" value={config.domain}
                                onChange={e => setConfig({ ...config, domain: e.target.value })} aria-label="Domain">
                                <option value="behavioural">Behavioural</option>
                                <option value="psychomotor">Psychomotor</option>
                            </select>
                        )}
                        {config.type === 'category' && (
                            <input className="input flex-1 min-w-48 text-sm" placeholder="Category name" required
                                value={config.name} onChange={e => setConfig({ ...config, name: e.target.value })} />
                        )}
                        {config.type === 'option' && (<>
                            <input className="input text-sm" placeholder="Label e.g. Excellent" required
                                value={config.label} onChange={e => setConfig({ ...config, label: e.target.value })} />
                            <input className="input text-sm" placeholder="Value e.g. excellent" required
                                value={config.value} onChange={e => setConfig({ ...config, value: e.target.value })} />
                        </>)}
                        <button className="btn-secondary text-sm">Add configuration</button>
                    </div>
                </form>
            </section>

            <section className="card p-5">
                <h3 className="font-semibold text-slate-800 mb-3">Submitted report-card preparations ({preparations.length})</h3>
                {!preparations.length && <p className="text-sm text-slate-500">No submitted preparations.</p>}
                <div className="space-y-3">
                    {preparations.map(p => (
                        <div key={p.id} className="border border-slate-200 rounded-lg p-3 text-sm">
                            <p className="font-medium text-slate-800">{p.class_name} · {p.exam_session}</p>
                            <p className="text-slate-600 mt-1">
                                Class teacher {p.teacher ?? '—'} · marks {p.percent_complete ?? '—'}% complete
                                {p.missing_entries ? ` · ${p.missing_entries} missing` : ''}
                            </p>
                            {p.class_teacher_comment && <p className="text-slate-500 mt-1">Comment: {p.class_teacher_comment}</p>}
                            <ApprovePreparation baseUrl={base_url} preparation={p} />
                            <ReturnForm url={`${base_url}/preparations/${p.id}/return`} label="Return to class teacher" />
                        </div>
                    ))}
                </div>
            </section>
        </div>
    )
}
