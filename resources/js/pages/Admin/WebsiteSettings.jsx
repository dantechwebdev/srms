import { Head, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import SharedSettingsNotice from '../../components/SharedSettingsNotice'

export default function WebsiteSettings({ content, apiKeys, issuedKey, publicUrl, sharedSettings }) {
    const canManageShared = sharedSettings?.can_manage ?? true
    const [tokenDismissed, setTokenDismissed] = useState(false)
    const { data, setData, put, processing, errors } = useForm({
        website_enabled:    content.enabled,
        website_tagline:    content.tagline,
        website_about:      content.about,
        website_admissions: content.admissions,
    })
    const keyForm = useForm({ label: '' })

    const submit = (e) => { e.preventDefault(); put('/admin/website') }
    const issueKey = (e) => { e.preventDefault(); keyForm.post('/admin/website/api-keys', { onSuccess: () => { keyForm.reset(); setTokenDismissed(false) } }) }
    const revokeKey = (key) => { if (confirm(`Revoke "${key.label}"? Any frontend using it will immediately lose access.`)) router.delete(`/admin/website/api-keys/${key.id}`) }

    return (
        <>
            <Head title="Public Website" />
            <AdminLayout title="Public Website">
                <div className="space-y-6 max-w-3xl">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Public Website</h2>
                            <p className="page-subtitle">
                                Your school's public homepage is live at{' '}
                                <a href={publicUrl} target="_blank" rel="noopener noreferrer" className="text-blue-700 hover:underline">{publicUrl}</a>
                            </p>
                        </div>
                    </div>

                    <SharedSettingsNotice sharedSettings={sharedSettings} />

                    <form onSubmit={submit} className="card p-5 space-y-4">
                        <label className="flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" disabled={!canManageShared} className="w-4 h-4 rounded border-slate-300" checked={data.website_enabled} onChange={e => setData('website_enabled', e.target.checked)} />
                            Public website enabled
                        </label>
                        <div>
                            <label className="label">Tagline</label>
                            <input className="input" disabled={!canManageShared} value={data.website_tagline} onChange={e => setData('website_tagline', e.target.value)} placeholder="A short line shown under your school name" />
                        </div>
                        <div>
                            <label className="label">About Us</label>
                            <textarea className="input" rows={5} disabled={!canManageShared} value={data.website_about} onChange={e => setData('website_about', e.target.value)} />
                        </div>
                        <div>
                            <label className="label">Admissions Information</label>
                            <textarea className="input" rows={5} disabled={!canManageShared} value={data.website_admissions} onChange={e => setData('website_admissions', e.target.value)} />
                        </div>
                        {canManageShared && (
                            <div className="flex justify-end">
                                <button type="submit" disabled={processing} className="btn-primary">{processing ? 'Saving…' : 'Save'}</button>
                            </div>
                        )}
                    </form>

                    <div className="card p-5 text-sm text-slate-600 space-y-2">
                        <p className="font-semibold text-slate-800">Using a bespoke website instead?</p>
                        <p>If you've commissioned your own website design, its developer can pull your school's public content (name, about, admissions, announcements) from a read-only API instead of you re-entering it twice. Issue them a key below.</p>
                    </div>

                    {issuedKey && !tokenDismissed && (
                        <div role="alert" className="card p-5 border-amber-300 bg-amber-50 space-y-3">
                            <p className="text-sm font-semibold text-amber-900">Copy this API key now — it will not be shown again.</p>
                            <code className="block break-all rounded bg-white border border-amber-200 px-3 py-2 text-sm font-mono text-slate-900 select-all">{issuedKey}</code>
                            <button type="button" className="btn-secondary text-sm" onClick={() => setTokenDismissed(true)}>I have saved it</button>
                        </div>
                    )}

                    <form onSubmit={issueKey} className="card p-5 flex gap-3 items-end">
                        <div className="flex-1">
                            <label className="label">New API key label</label>
                            <input className="input" disabled={!canManageShared} value={keyForm.data.label} onChange={e => keyForm.setData('label', e.target.value)} placeholder="e.g. Acme Web Studio — bespoke site" />
                            {keyForm.errors.label && <p className="text-xs text-red-600 mt-1">{keyForm.errors.label}</p>}
                        </div>
                        <button type="submit" disabled={keyForm.processing || !canManageShared} className="btn-primary">{keyForm.processing ? 'Issuing…' : 'Issue Key'}</button>
                    </form>

                    <div className="card overflow-hidden">
                        <div className="px-5 py-3 bg-slate-50 border-b border-slate-200 font-semibold text-sm text-slate-800">API Keys</div>
                        {apiKeys.length === 0 ? (
                            <p className="px-5 py-6 text-sm text-slate-500">No keys issued.</p>
                        ) : (
                            <table className="table">
                                <thead><tr><th>Label</th><th>Prefix</th><th>Last used</th><th>Status</th><th /></tr></thead>
                                <tbody>
                                    {apiKeys.map(k => (
                                        <tr key={k.id}>
                                            <td className="font-medium text-slate-800">{k.label}</td>
                                            <td className="font-mono text-xs">{k.key_prefix}…</td>
                                            <td className="text-xs text-slate-500">{k.last_used_at ? new Date(k.last_used_at).toLocaleString('en-NG') : 'Never'}</td>
                                            <td>{k.is_valid ? <span className="badge-green text-xs">Active</span> : <span className="badge-red text-xs">Revoked</span>}</td>
                                            <td className="text-right">{k.is_valid && canManageShared && <button className="text-sm text-red-600 hover:underline" onClick={() => revokeKey(k)}>Revoke</button>}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </div>
                </div>
            </AdminLayout>
        </>
    )
}
