import { Head, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { EmptyState } from '../../components/ui'

export default function FeeCategories({ categories }) {
    const [editing, setEditing] = useState(null)
    const { data, setData, post, put, processing, errors, reset } = useForm({ name: '', description: '', is_active: true })

    const startCreate = () => { setEditing('new'); reset() }
    const startEdit = (c) => { setEditing(c.id); setData({ name: c.name, description: c.description ?? '', is_active: c.is_active }) }

    const submit = (e) => {
        e.preventDefault()
        const onSuccess = () => setEditing(null)
        if (editing === 'new') post('/admin/fees/categories', { onSuccess })
        else put(`/admin/fees/categories/${editing}`, { onSuccess })
    }

    return (
        <>
            <Head title="Fee Categories" />
            <AdminLayout title="Fee Categories">
                <div className="space-y-5 max-w-3xl">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Fee Categories</h2>
                            <p className="page-subtitle">Tuition, PTA levy, textbooks — the items a fee structure is built from.</p>
                        </div>
                        {editing === null && <button className="btn-primary" onClick={startCreate}>New Category</button>}
                    </div>

                    {editing !== null && (
                        <form onSubmit={submit} className="card p-5 space-y-3">
                            <div>
                                <label className="label" htmlFor="cat-name">Name</label>
                                <input id="cat-name" className="input" value={data.name} onChange={e => setData('name', e.target.value)} />
                                {errors.name && <p className="text-xs text-red-600 mt-1">{errors.name}</p>}
                            </div>
                            <div>
                                <label className="label" htmlFor="cat-desc">Description</label>
                                <textarea id="cat-desc" className="input" rows={2} value={data.description} onChange={e => setData('description', e.target.value)} />
                            </div>
                            <label className="flex items-center gap-2 text-sm text-slate-700">
                                <input type="checkbox" className="w-4 h-4 rounded border-slate-300" checked={data.is_active} onChange={e => setData('is_active', e.target.checked)} />
                                Active
                            </label>
                            <div className="flex gap-2 justify-end">
                                <button type="button" className="btn-secondary" onClick={() => setEditing(null)}>Cancel</button>
                                <button type="submit" disabled={processing} className="btn-primary">{processing ? 'Saving…' : 'Save'}</button>
                            </div>
                        </form>
                    )}

                    <div className="card overflow-hidden">
                        {categories.length === 0 ? (
                            <EmptyState title="No fee categories yet" description="Create one to start building fee structures." />
                        ) : (
                            <table className="table">
                                <thead><tr><th>Name</th><th>Description</th><th>Status</th><th /></tr></thead>
                                <tbody>
                                    {categories.map(c => (
                                        <tr key={c.id}>
                                            <td className="font-medium text-slate-800">{c.name}</td>
                                            <td className="text-sm text-slate-500">{c.description || '—'}</td>
                                            <td>{c.is_active ? <span className="badge-green text-xs">Active</span> : <span className="badge-gray text-xs">Inactive</span>}</td>
                                            <td className="text-right"><button className="text-sm text-blue-700 hover:underline" onClick={() => startEdit(c)}>Edit</button></td>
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
