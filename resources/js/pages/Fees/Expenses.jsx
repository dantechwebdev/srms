import { Head, router, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { EmptyState, Pagination } from '../../components/ui'
import { formatNaira } from '../../hooks/useCurrency'

const STATUS_CLS = { pending: 'badge-blue', approved: 'badge-green', rejected: 'badge-red' }

export default function Expenses({ expenses, categories, terms }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        expense_category_id: '', term_id: '', amount: '', description: '', incurred_on: new Date().toISOString().split('T')[0],
    })

    const submit = (e) => { e.preventDefault(); post('/admin/fees/expenses', { onSuccess: () => reset('amount', 'description') }) }
    const decide = (expense, approve) => router.post(`/admin/fees/expenses/${expense.id}/decide`, { approve }, { preserveScroll: true })

    return (
        <>
            <Head title="Expenses" />
            <AdminLayout title="Expenses">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Expenses</h2>
                            <p className="page-subtitle">{expenses.total} record{expenses.total !== 1 ? 's' : ''}</p>
                        </div>
                    </div>

                    <form onSubmit={submit} className="card p-5 grid sm:grid-cols-5 gap-3 items-end">
                        <div>
                            <label className="label">Category</label>
                            <select className="input" value={data.expense_category_id} onChange={e => setData('expense_category_id', e.target.value)}>
                                <option value="">Select…</option>
                                {categories.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </select>
                        </div>
                        <div>
                            <label className="label">Term (optional)</label>
                            <select className="input" value={data.term_id} onChange={e => setData('term_id', e.target.value)}>
                                <option value="">—</option>
                                {terms.map(t => <option key={t.id} value={t.id}>{t.name}</option>)}
                            </select>
                        </div>
                        <div><label className="label">Amount (₦)</label><input type="number" min="0.01" step="0.01" className="input" value={data.amount} onChange={e => setData('amount', e.target.value)} /></div>
                        <div><label className="label">Date</label><input type="date" className="input" value={data.incurred_on} onChange={e => setData('incurred_on', e.target.value)} /></div>
                        <div className="sm:col-span-5">
                            <label className="label">Description</label>
                            <input className="input" value={data.description} onChange={e => setData('description', e.target.value)} placeholder="What was this for?" />
                        </div>
                        <button type="submit" disabled={processing} className="btn-primary">{processing ? 'Saving…' : 'Record Expense'}</button>
                        {Object.keys(errors).length > 0 && <p className="text-xs text-red-600 sm:col-span-5">Please check the fields above.</p>}
                    </form>

                    <div className="card overflow-hidden">
                        {expenses.data.length === 0 ? (
                            <EmptyState title="No expenses recorded" description="Record one above to get started." />
                        ) : (
                            <>
                                <table className="table">
                                    <thead><tr><th>Date</th><th>Category</th><th>Description</th><th className="text-right">Amount</th><th>Recorded by</th><th>Status</th><th /></tr></thead>
                                    <tbody>
                                        {expenses.data.map(exp => (
                                            <tr key={exp.id}>
                                                <td className="text-sm">{exp.incurred_on}</td>
                                                <td className="text-sm">{exp.category?.name}</td>
                                                <td className="text-sm text-slate-600">{exp.description}</td>
                                                <td className="text-right font-mono">{formatNaira(exp.amount)}</td>
                                                <td className="text-sm text-slate-500">{exp.recorded_by?.name ?? '—'}</td>
                                                <td><span className={`${STATUS_CLS[exp.status]} text-xs capitalize`}>{exp.status}</span></td>
                                                <td className="text-right whitespace-nowrap">
                                                    {exp.status === 'pending' && (
                                                        <>
                                                            <button className="text-xs text-green-700 hover:underline mr-3" onClick={() => decide(exp, true)}>Approve</button>
                                                            <button className="text-xs text-red-600 hover:underline" onClick={() => decide(exp, false)}>Reject</button>
                                                        </>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                                <Pagination meta={expenses} onPageChange={(page) => router.get('/admin/fees/expenses', { page }, { preserveState: true })} />
                            </>
                        )}
                    </div>
                </div>
            </AdminLayout>
        </>
    )
}
