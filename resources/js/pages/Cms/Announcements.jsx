import { Head, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { ConfirmModal } from '../../components/ui'
import { useLearnerTerms } from '../../hooks/useLabels'

export default function Announcements({ announcements, classes = [] }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const [editTarget, setEdit]     = useState(null)
    const [deleteTarget, setDelete] = useState(null)
    const [showCreate, setCreate]   = useState(false)

    const createForm = useForm({ title: '', body: '', audience: 'all', is_published: false, expires_at: '', status: 'draft', scheduled_for: '', attachment: null, target_class_id: '' })
    const editForm   = useForm({ title: '', body: '', audience: 'all', is_published: false, expires_at: '', status: 'draft', scheduled_for: '', attachment: null, target_class_id: '' })

    const openEdit = (a) => {
        setEdit(a)
        editForm.setData({ title: a.title, body: a.body, audience: a.audience,
            is_published: a.is_published, expires_at: a.expires_at?.split('T')[0] ?? '',
            status: a.status ?? (a.is_published ? 'published' : 'draft'),
            scheduled_for: a.scheduled_for?.slice(0, 16) ?? '', attachment: null, target_class_id: a.target_class_id ?? '' })
    }

    const AudienceBadge = ({ audience }) => {
        const colors = { all: 'badge-blue', students: 'badge-green', teachers: 'badge-purple', parents: 'badge-orange' }
        return <span className={colors[audience] ?? 'badge-gray'}>{audience === 'students' ? learnerTerms : audience}</span>
    }

    const AnnouncementForm = ({ form, onSubmit, onClose, title }) => (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
            <div className="card w-full max-w-lg p-6 shadow-lg">
                <h3 className="font-semibold text-slate-900 mb-4">{title}</h3>
                <form onSubmit={onSubmit} className="space-y-4">
                    <div>
                        <label className="label">Title <span className="text-red-500">*</span></label>
                        <input className={`input ${form.errors.title ? 'input-error' : ''}`}
                            value={form.data.title} onChange={e => form.setData('title', e.target.value)} />
                        {form.errors.title && <p className="form-error">{form.errors.title}</p>}
                    </div>
                    <div>
                        <label className="label">Message <span className="text-red-500">*</span></label>
                        <textarea className="input resize-none" rows={4}
                            value={form.data.body} onChange={e => form.setData('body', e.target.value)} />
                    </div>
                    <div className="grid grid-cols-2 gap-4">
                        <div>
                            <label className="label">Audience</label>
                            <select className="input" value={form.data.audience}
                                onChange={e => form.setData('audience', e.target.value)}>
                                <option value="all">Everyone</option>
                                <option value="students">{learnerLabels} only</option>
                                <option value="teachers">Teachers only</option>
                                <option value="parents">Parents only</option>
                                <option value="public">Public website</option>
                            </select>
                        </div>
                        <div>
                            <label className="label">Expires at</label>
                            <input type="date" className="input" value={form.data.expires_at}
                                onChange={e => form.setData('expires_at', e.target.value)} />
                        </div>
                    </div>
                    <div className="grid grid-cols-2 gap-4">
                        <div>
                            <label className="label">Status</label>
                            <select className="input" value={form.data.status ?? 'draft'}
                                onChange={e => form.setData({ ...form.data, status: e.target.value, is_published: ['published', 'scheduled'].includes(e.target.value) })}>
                                <option value="draft">Draft</option>
                                <option value="scheduled">Scheduled</option>
                                <option value="published">Published</option>
                                <option value="archived">Archived</option>
                            </select>
                        </div>
                        <div>
                            <label className="label">Schedule for</label>
                            <input type="datetime-local" className="input" value={form.data.scheduled_for ?? ''}
                                onChange={e => form.setData('scheduled_for', e.target.value)} />
                        </div>
                    </div>
                    <div>
                        <label className="label">Target class (optional)</label>
                        <select className="input" value={form.data.target_class_id ?? ''}
                            onChange={e => form.setData('target_class_id', e.target.value)}>
                            <option value="">All classes</option>
                            {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                        </select>
                    </div>
                    <div>
                        <label className="label">Attachment (optional, max 5 MB)</label>
                        <input type="file" className="input" onChange={e => form.setData('attachment', e.target.files[0] ?? null)} />
                    </div>
                    <div className="flex gap-3 justify-end pt-2">
                        <button type="button" onClick={onClose} className="btn-secondary">Cancel</button>
                        <button type="submit" disabled={form.processing} className="btn-primary">
                            {form.processing ? 'Saving…' : 'Save'}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    )

    return (
        <>
            <Head title="Announcements" />
            <AdminLayout title="Announcements">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Announcements</h2>
                            <p className="page-subtitle">{announcements.length} announcement{announcements.length !== 1 ? 's' : ''}</p>
                        </div>
                        <button onClick={() => setCreate(true)} className="btn-primary">New Announcement</button>
                    </div>

                    <div className="card overflow-hidden">
                        {announcements.length === 0 ? (
                            <div className="px-6 py-10 text-center text-slate-500 text-sm">No announcements yet.</div>
                        ) : (
                            <table className="table">
                                <thead><tr>
                                    <th>Title</th><th>Audience</th><th>Status</th><th>Expires</th><th className="text-right">Actions</th>
                                </tr></thead>
                                <tbody>
                                    {announcements.map(a => (
                                        <tr key={a.id}>
                                            <td>
                                                <p className="font-medium text-slate-800">{a.title}</p>
                                                <p className="text-xs text-slate-400 truncate max-w-xs">{a.body.substring(0, 80)}{a.body.length > 80 ? '…' : ''}</p>
                                            </td>
                                            <td><AudienceBadge audience={a.audience} /></td>
                                            <td>
                                                <span className={a.is_published ? 'badge-green' : 'badge-gray'}>
                                                    {a.status ? a.status[0].toUpperCase() + a.status.slice(1) : (a.is_published ? 'Published' : 'Draft')}
                                                </span>
                                            </td>
                                            <td className="text-slate-500 text-xs">
                                                {a.expires_at ? new Date(a.expires_at).toLocaleDateString() : 'Never'}
                                            </td>
                                            <td className="text-right">
                                                <div className="flex gap-1 justify-end">
                                                    <button onClick={() => openEdit(a)} className="btn-ghost px-2 py-1 text-xs">Edit</button>
                                                    {a.attachment_path && <a href={`/admin/cms/announcements/${a.id}/attachment`} className="btn-ghost px-2 py-1 text-xs">Attachment</a>}
                                                    {a.status !== 'archived' && <button onClick={() => router.post(`/admin/cms/announcements/${a.id}/archive`, {}, { preserveScroll: true })} className="btn-ghost px-2 py-1 text-xs">Archive</button>}
                                                    <button onClick={() => setDelete(a)} className="btn-ghost px-2 py-1 text-xs text-red-600">Delete</button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </div>
                </div>

                {showCreate && (
                    <AnnouncementForm
                        form={createForm}
                        title="New Announcement"
                        onSubmit={e => { e.preventDefault(); createForm.post('/admin/cms/announcements', { onSuccess: () => { setCreate(false); createForm.reset() } }) }}
                        onClose={() => setCreate(false)}
                    />
                )}
                {editTarget && (
                    <AnnouncementForm
                        form={editForm}
                        title="Edit Announcement"
                        onSubmit={e => { e.preventDefault(); router.post(`/admin/cms/announcements/${editTarget.id}`, { ...editForm.data, _method: 'put' }, { forceFormData: true, onSuccess: () => setEdit(null) }) }}
                        onClose={() => setEdit(null)}
                    />
                )}
                <ConfirmModal
                    open={!!deleteTarget}
                    title="Delete announcement"
                    message={`Delete "${deleteTarget?.title}"?`}
                    confirmLabel="Delete"
                    dangerous
                    onConfirm={() => router.delete(`/admin/cms/announcements/${deleteTarget.id}`, { onSuccess: () => setDelete(null) })}
                    onCancel={() => setDelete(null)}
                />
            </AdminLayout>
        </>
    )
}
