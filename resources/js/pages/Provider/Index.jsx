import { Head, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { ConfirmModal } from '../../components/ui'
import { useLearnerTerms } from '../../hooks/useLabels'
import SharedSettingsNotice from '../../components/SharedSettingsNotice'

const fmt = (iso) => (iso ? new Date(iso).toLocaleString('en-NG', { dateStyle: 'medium', timeStyle: 'short' }) : '—')

const OUTCOME_CLS = {
    success: 'bg-green-100 text-green-800',
    denied:  'bg-amber-100 text-amber-800',
    error:   'bg-red-100 text-red-800',
}

export default function ProviderIndex({ installation, credentials, auditLog, availableScopes, issuedToken, urls, sharedSettings }) {
    const canManageShared = sharedSettings?.can_manage ?? true
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const [tokenDismissed, setTokenDismissed] = useState(false)
    const [copied, setCopied]                 = useState(false)
    const [revoking, setRevoking]             = useState(null)

    const { data, setData, post, processing, errors, reset } = useForm({ label: '', scopes: [], expires_at: '' })

    const toggleScope = (scope) => {
        setData('scopes', data.scopes.includes(scope) ? data.scopes.filter(s => s !== scope) : [...data.scopes, scope])
    }

    const issue = (e) => {
        e.preventDefault()
        post(urls.store, { preserveScroll: true, onSuccess: () => { reset(); setTokenDismissed(false) } })
    }

    const setEnabled = (enabled) => router.put(urls.toggle, { enabled }, { preserveScroll: true })

    const copyToken = async () => {
        try {
            await navigator.clipboard.writeText(issuedToken)
            setCopied(true)
            setTimeout(() => setCopied(false), 2000)
        } catch {
            setCopied(false)
        }
    }

    return (
        <>
            <Head title="Provider Access" />
            <AdminLayout title="Provider Access">
                <div className="space-y-6 max-w-5xl">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Provider Access</h2>
                            <p className="page-subtitle">
                                Control what your technical-support provider can do on this installation.
                            </p>
                        </div>
                    </div>

                    <SharedSettingsNotice sharedSettings={sharedSettings} />

                    <div className="card p-5 text-sm text-slate-600 space-y-2">
                        <p>
                            This school application works fully on its own. Provider access is optional and exists so an
                            authorised provider can run health checks and approved maintenance for you.
                        </p>
                        <ul className="list-disc pl-5 space-y-1">
                            <li>A provider can do only what the credentials you issue below allow — each credential has its own permissions and expiry.</li>
                            <li>Every provider request, including refused ones, is recorded in the log at the bottom of this page.</li>
                            <li>The provider never receives {learnerTerm}, grade, guardian, or financial records through this channel.</li>
                            <li>You can revoke any credential, or switch provider access off entirely, at any time.</li>
                        </ul>
                    </div>

                    {/* Identity + master switch */}
                    <div className="card p-5 flex flex-wrap items-center justify-between gap-4">
                        <dl className="grid grid-cols-2 sm:grid-cols-4 gap-x-8 gap-y-2 text-sm">
                            <div><dt className="text-xs text-slate-400">Installation ID</dt><dd className="font-mono font-medium text-slate-800">{installation.installation_id}</dd></div>
                            <div><dt className="text-xs text-slate-400">Version</dt><dd className="text-slate-800">{installation.app_version ?? '—'}</dd></div>
                            <div><dt className="text-xs text-slate-400">Last provider contact</dt><dd className="text-slate-800">{fmt(installation.last_contact)}</dd></div>
                            <div>
                                <dt className="text-xs text-slate-400">Provider access</dt>
                                <dd className={installation.enabled ? 'text-green-700 font-medium' : 'text-slate-500 font-medium'}>
                                    {installation.enabled ? 'Enabled' : 'Off'}
                                </dd>
                            </div>
                        </dl>
                        {canManageShared && (installation.enabled
                            ? <button type="button" className="btn-secondary text-sm" onClick={() => setEnabled(false)}>Switch provider access off</button>
                            : <button type="button" className="btn-primary text-sm" onClick={() => setEnabled(true)}>Switch provider access on</button>)}
                    </div>

                    {/* One-time token */}
                    {issuedToken && !tokenDismissed && (
                        <div role="alert" className="card p-5 border-amber-300 bg-amber-50 space-y-3">
                            <p className="text-sm font-semibold text-amber-900">Copy this credential now — it will not be shown again.</p>
                            <p className="text-xs text-amber-800">Only a hash is stored. If it is lost, revoke it and issue a new one.</p>
                            <code className="block break-all rounded bg-white border border-amber-200 px-3 py-2 text-sm font-mono text-slate-900 select-all">{issuedToken}</code>
                            <div className="flex gap-2">
                                <button type="button" className="btn-primary text-sm" onClick={copyToken}>{copied ? 'Copied' : 'Copy'}</button>
                                <button type="button" className="btn-secondary text-sm" onClick={() => setTokenDismissed(true)}>I have saved it</button>
                            </div>
                        </div>
                    )}

                    {/* Issue credential */}
                    <form onSubmit={issue} className="card p-5 space-y-4">
                        <h3 className="font-semibold text-slate-900">Issue a new credential</h3>
                        <div className="grid sm:grid-cols-2 gap-4">
                            <div>
                                <label className="label" htmlFor="cred-label">Label</label>
                                <input id="cred-label" className="input" disabled={!canManageShared} value={data.label} placeholder="e.g. Nexora support — Term 1"
                                    onChange={e => setData('label', e.target.value)} />
                                {errors.label && <p className="text-xs text-red-600 mt-1">{errors.label}</p>}
                            </div>
                            <div>
                                <label className="label" htmlFor="cred-expiry">Expires (optional)</label>
                                <input id="cred-expiry" type="date" className="input" disabled={!canManageShared} value={data.expires_at}
                                    onChange={e => setData('expires_at', e.target.value)} />
                                {errors.expires_at && <p className="text-xs text-red-600 mt-1">{errors.expires_at}</p>}
                            </div>
                        </div>
                        <fieldset>
                            <legend className="label">Permissions</legend>
                            <div className="grid sm:grid-cols-2 gap-2">
                                {Object.entries(availableScopes).map(([scope, description]) => (
                                    <label key={scope} className="flex items-start gap-2 text-sm text-slate-700">
                                        <input type="checkbox" disabled={!canManageShared} className="mt-0.5 w-4 h-4 rounded border-slate-300"
                                            checked={data.scopes.includes(scope)} onChange={() => toggleScope(scope)} />
                                        <span><span className="font-medium">{description}</span> <span className="text-xs text-slate-400 font-mono">{scope}</span></span>
                                    </label>
                                ))}
                            </div>
                            {errors.scopes && <p className="text-xs text-red-600 mt-1">{errors.scopes}</p>}
                        </fieldset>
                        <div className="flex justify-end">
                            <button type="submit" disabled={processing || !canManageShared} className="btn-primary">{processing ? 'Issuing…' : 'Issue credential'}</button>
                        </div>
                    </form>

                    {/* Credentials */}
                    <div className="card overflow-hidden">
                        <div className="px-5 py-3 bg-slate-50 border-b border-slate-200 font-semibold text-slate-800 text-sm">Issued credentials</div>
                        {credentials.length === 0 ? (
                            <p className="px-5 py-6 text-sm text-slate-500">No credentials issued.</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="table">
                                    <thead><tr><th>Label</th><th>Prefix</th><th>Permissions</th><th>Expires</th><th>Last used</th><th>Status</th><th /></tr></thead>
                                    <tbody>
                                        {credentials.map(c => (
                                            <tr key={c.id}>
                                                <td className="font-medium text-slate-800">{c.label}</td>
                                                <td className="font-mono text-xs">{c.token_prefix}…</td>
                                                <td className="text-xs text-slate-500">{c.scopes.join(', ')}</td>
                                                <td className="text-xs">{c.expires_at ? fmt(c.expires_at) : 'Never'}</td>
                                                <td className="text-xs">{fmt(c.last_used_at)}{c.last_used_ip ? ` · ${c.last_used_ip}` : ''}</td>
                                                <td>{c.revoked_at ? <span className="badge-red text-xs">Revoked</span> : c.is_valid ? <span className="badge-green text-xs">Active</span> : <span className="badge-gray text-xs">Expired</span>}</td>
                                                <td className="text-right">
                                                    {!c.revoked_at && canManageShared && <button type="button" className="text-sm text-red-600 hover:underline" onClick={() => setRevoking(c)}>Revoke</button>}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>

                    {/* Audit log */}
                    <div className="card overflow-hidden">
                        <div className="px-5 py-3 bg-slate-50 border-b border-slate-200 font-semibold text-slate-800 text-sm">Provider activity log (latest 50)</div>
                        {auditLog.length === 0 ? (
                            <p className="px-5 py-6 text-sm text-slate-500">No provider activity yet.</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="table">
                                    <thead><tr><th>When</th><th>Action</th><th>Outcome</th><th>Reason</th><th>Credential</th><th>IP</th></tr></thead>
                                    <tbody>
                                        {auditLog.map((l, i) => (
                                            <tr key={i}>
                                                <td className="text-xs whitespace-nowrap">{fmt(l.at)}</td>
                                                <td className="font-mono text-xs">{l.action}</td>
                                                <td><span className={`px-2 py-0.5 rounded text-xs font-medium ${OUTCOME_CLS[l.outcome] ?? 'bg-slate-100 text-slate-700'}`}>{l.outcome}</span></td>
                                                <td className="text-xs text-slate-500">{l.reason ?? '—'}</td>
                                                <td className="text-xs">{l.credential ?? '—'}</td>
                                                <td className="font-mono text-xs">{l.ip ?? '—'}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                </div>

                <ConfirmModal
                    open={!!revoking}
                    title="Revoke credential"
                    message={revoking ? `Revoke “${revoking.label}”? Anything using it will immediately lose access. This cannot be undone.` : ''}
                    confirmLabel="Revoke"
                    dangerous
                    onCancel={() => setRevoking(null)}
                    onConfirm={() => { router.delete(revoking.revoke_url, { preserveScroll: true }); setRevoking(null) }}
                />
            </AdminLayout>
        </>
    )
}
