import { Head, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { EmptyState, Pagination } from '../../components/ui'

const CATEGORIES = ['admission', 'testimonial', 'staff_credential', 'notice', 'policy', 'certificate', 'other']
const VISIBILITY_LABEL = { owner_only: 'Owner only', staff: 'Staff', public: 'Any logged-in user' }

function formatSize(bytes) {
    if (!bytes) return '—'
    const kb = bytes / 1024
    return kb < 1024 ? `${kb.toFixed(0)} KB` : `${(kb / 1024).toFixed(1)} MB`
}

export default function DocumentsIndex({ documents, filters }) {
    const [showForm, setShowForm] = useState(false)
    const { data, setData, post, processing, errors, reset } = useForm({
        file: null, title: '', category: 'other', visibility: 'staff', owner_type: '', owner_id: '',
    })

    const submit = (e) => {
        e.preventDefault()
        post('/admin/documents', {
            forceFormData: true,
            onSuccess: () => { reset(); setShowForm(false) },
        })
    }

    const remove = (doc) => { if (confirm(`Remove "${doc.title}"? This cannot be undone.`)) router.delete(`/admin/documents/${doc.id}`, { preserveScroll: true }) }
    const filterByCategory = (category) => router.get('/admin/documents', { category }, { preserveState: true })

    return (
        <>
            <Head title="Documents" />
            <AdminLayout title="Documents">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Documents</h2>
                            <p className="page-subtitle">{documents.total} file{documents.total !== 1 ? 's' : ''}</p>
                        </div>
                        {!showForm && <button className="btn-primary" onClick={() => setShowForm(true)}>Upload Document</button>}
                    </div>

                    {showForm && (
                        <form onSubmit={submit} className="card p-5 space-y-3" encType="multipart/form-data">
                            <div>
                                <label className="label">File</label>
                                <input type="file" className="input" onChange={e => setData('file', e.target.files[0])} />
                                {errors.file && <p className="text-xs text-red-600 mt-1">{errors.file}</p>}
                            </div>
                            <div className="grid sm:grid-cols-3 gap-3">
                                <div>
                                    <label className="label">Title</label>
                                    <input className="input" value={data.title} onChange={e => setData('title', e.target.value)} />
                                </div>
                                <div>
                                    <label className="label">Category</label>
                                    <select className="input" value={data.category} onChange={e => setData('category', e.target.value)}>
                                        {CATEGORIES.map(c => <option key={c} value={c}>{c.replace('_', ' ')}</option>)}
                                    </select>
                                </div>
                                <div>
                                    <label className="label">Who can view it</label>
                                    <select className="input" value={data.visibility} onChange={e => setData('visibility', e.target.value)}>
                                        {Object.entries(VISIBILITY_LABEL).map(([v, label]) => <option key={v} value={v}>{label}</option>)}
                                    </select>
                                </div>
                            </div>
                            {errors.general && <p className="text-xs text-red-600">{errors.general}</p>}
                            <div className="flex justify-end gap-2">
                                <button type="button" className="btn-secondary" onClick={() => { setShowForm(false); reset() }}>Cancel</button>
                                <button type="submit" disabled={processing} className="btn-primary">{processing ? 'Uploading…' : 'Upload'}</button>
                            </div>
                        </form>
                    )}

                    <div className="card p-4 flex flex-wrap gap-2">
                        <button className={`text-xs px-2.5 py-1 rounded border ${!filters.category ? 'border-blue-300 bg-blue-50 text-blue-700' : 'border-slate-200 text-slate-500'}`} onClick={() => filterByCategory('')}>All</button>
                        {CATEGORIES.map(c => (
                            <button key={c} onClick={() => filterByCategory(c)}
                                className={`text-xs px-2.5 py-1 rounded border capitalize ${filters.category === c ? 'border-blue-300 bg-blue-50 text-blue-700' : 'border-slate-200 text-slate-500'}`}>
                                {c.replace('_', ' ')}
                            </button>
                        ))}
                    </div>

                    <div className="card overflow-hidden">
                        {documents.data.length === 0 ? (
                            <EmptyState title="No documents uploaded" description="Upload one above to get started." />
                        ) : (
                            <>
                                <table className="table">
                                    <thead><tr><th>Title</th><th>Category</th><th>Visibility</th><th>Size</th><th>Uploaded by</th><th /></tr></thead>
                                    <tbody>
                                        {documents.data.map(doc => (
                                            <tr key={doc.id}>
                                                <td>
                                                    <a href={`/admin/documents/${doc.id}/download`} target="_blank" rel="noopener noreferrer" className="text-blue-700 hover:underline font-medium">{doc.title}</a>
                                                </td>
                                                <td className="text-sm capitalize">{doc.category.replace('_', ' ')}</td>
                                                <td className="text-sm">{VISIBILITY_LABEL[doc.visibility]}</td>
                                                <td className="text-sm text-slate-500">{formatSize(doc.size_bytes)}</td>
                                                <td className="text-sm text-slate-500">{doc.uploaded_by?.name ?? '—'}</td>
                                                <td className="text-right"><button className="text-sm text-red-600 hover:underline" onClick={() => remove(doc)}>Remove</button></td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                                <Pagination meta={documents} onPageChange={(page) => router.get('/admin/documents', { ...filters, page }, { preserveState: true })} />
                            </>
                        )}
                    </div>
                </div>
            </AdminLayout>
        </>
    )
}
