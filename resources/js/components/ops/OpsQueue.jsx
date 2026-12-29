import { router, useForm } from '@inertiajs/react'
import { useState } from 'react'

function ReturnForm({ url, label }) {
    const [reason, setReason] = useState('')
    const { processing } = useForm({})
    return (
        <form className="flex flex-wrap gap-2 mt-2" onSubmit={e => {
            e.preventDefault()
            router.post(url, { reason }, { preserveScroll: true })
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

export default function OpsQueue({ corrections = [], issues = [], submissions = [], preparations = [], base_url }) {
    const decide = (url, data) => router.post(url, data, { preserveScroll: true })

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
