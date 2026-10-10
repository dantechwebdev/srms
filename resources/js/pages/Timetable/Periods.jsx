import { Head, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { EmptyState } from '../../components/ui'

export default function Periods({ periods }) {
    const [editing, setEditing] = useState(null)
    const { data, setData, post, put, processing, errors, reset } = useForm({
        name: '', start_time: '', end_time: '', sequence: periods.length + 1, is_break: false,
    })

    const startCreate = () => { setEditing('new'); reset(); setData('sequence', periods.length + 1) }
    const startEdit = (p) => { setEditing(p.id); setData({ name: p.name, start_time: p.start_time?.slice(0, 5), end_time: p.end_time?.slice(0, 5), sequence: p.sequence, is_break: p.is_break }) }

    const submit = (e) => {
        e.preventDefault()
        const onSuccess = () => setEditing(null)
        if (editing === 'new') post('/admin/timetable/periods', { onSuccess })
        else put(`/admin/timetable/periods/${editing}`, { onSuccess })
    }

    const remove = (p) => { if (confirm(`Remove "${p.name}"? Any timetable entries using it will also be removed.`)) router.delete(`/admin/timetable/periods/${p.id}`) }

    return (
        <>
            <Head title="Periods" />
            <AdminLayout title="Periods">
                <div className="space-y-5 max-w-2xl">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Periods</h2>
                            <p className="page-subtitle">Your school's daily period structure — set this up once.</p>
                        </div>
                        {editing === null && <button className="btn-primary" onClick={startCreate}>Add Period</button>}
                    </div>

                    {editing !== null && (
                        <form onSubmit={submit} className="card p-5 grid grid-cols-2 gap-3">
                            <div><label className="label">Name</label><input className="input" value={data.name} onChange={e => setData('name', e.target.value)} placeholder="e.g. Period 1, Break" /></div>
                            <div><label className="label">Order</label><input type="number" min="1" className="input" value={data.sequence} onChange={e => setData('sequence', e.target.value)} /></div>
                            <div><label className="label">Start time</label><input type="time" className="input" value={data.start_time} onChange={e => setData('start_time', e.target.value)} /></div>
                            <div><label className="label">End time</label><input type="time" className="input" value={data.end_time} onChange={e => setData('end_time', e.target.value)} /></div>
                            <label className="flex items-center gap-2 text-sm col-span-2">
                                <input type="checkbox" className="w-4 h-4 rounded border-slate-300" checked={data.is_break} onChange={e => setData('is_break', e.target.checked)} /> This is a break/lunch period
                            </label>
                            {(errors.name || errors.start_time || errors.end_time || errors.sequence) && (
                                <p className="text-xs text-red-600 col-span-2">Please check the fields above — end time must be after start time.</p>
                            )}
                            <div className="col-span-2 flex justify-end gap-2">
                                <button type="button" className="btn-secondary" onClick={() => setEditing(null)}>Cancel</button>
                                <button type="submit" disabled={processing} className="btn-primary">{processing ? 'Saving…' : 'Save'}</button>
                            </div>
                        </form>
                    )}

                    <div className="card overflow-hidden">
                        {periods.length === 0 ? (
                            <EmptyState title="No periods configured" description="Add your school's period structure to start building timetables." />
                        ) : (
                            <table className="table">
                                <thead><tr><th>#</th><th>Name</th><th>Time</th><th /><th /></tr></thead>
                                <tbody>
                                    {periods.map(p => (
                                        <tr key={p.id} className={p.is_break ? 'bg-slate-50' : ''}>
                                            <td className="text-slate-400 text-xs">{p.sequence}</td>
                                            <td className="font-medium text-slate-800">{p.name}{p.is_break && <span className="badge-gray text-xs ml-2">Break</span>}</td>
                                            <td className="text-sm font-mono text-slate-500">{p.start_time?.slice(0, 5)}–{p.end_time?.slice(0, 5)}</td>
                                            <td className="text-right"><button className="text-sm text-blue-700 hover:underline" onClick={() => startEdit(p)}>Edit</button></td>
                                            <td className="text-right"><button className="text-sm text-red-600 hover:underline" onClick={() => remove(p)}>Remove</button></td>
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
