import { Head, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { EmptyState } from '../../components/ui'
import { useLabels } from '../../hooks/useLabels'
import { formatNaira } from '../../hooks/useCurrency'

export default function FeeStructures({ structures, categories, classes, terms }) {
    const labels = useLabels()
    const { data, setData, post, processing, errors, reset } = useForm({
        fee_category_id: '', class_id: '', term_id: '', amount: '', is_mandatory: true,
    })

    const submit = (e) => { e.preventDefault(); post('/admin/fees/structures', { onSuccess: () => reset() }) }

    return (
        <>
            <Head title="Fee Structures" />
            <AdminLayout title="Fee Structures">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Fee Structures</h2>
                            <p className="page-subtitle">What each {labels.class.toLowerCase()} owes, per {labels.term.toLowerCase()}, per category.</p>
                        </div>
                    </div>

                    <form onSubmit={submit} className="card p-5 grid sm:grid-cols-5 gap-3 items-end">
                        <div>
                            <label className="label" htmlFor="fs-cat">Category</label>
                            <select id="fs-cat" className="input" value={data.fee_category_id} onChange={e => setData('fee_category_id', e.target.value)}>
                                <option value="">Select…</option>
                                {categories.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </select>
                        </div>
                        <div>
                            <label className="label" htmlFor="fs-class">{labels.class}</label>
                            <select id="fs-class" className="input" value={data.class_id} onChange={e => setData('class_id', e.target.value)}>
                                <option value="">Select…</option>
                                {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </select>
                        </div>
                        <div>
                            <label className="label" htmlFor="fs-term">{labels.term}</label>
                            <select id="fs-term" className="input" value={data.term_id} onChange={e => setData('term_id', e.target.value)}>
                                <option value="">Select…</option>
                                {terms.map(t => <option key={t.id} value={t.id}>{t.academic_session?.name} — {t.name}</option>)}
                            </select>
                        </div>
                        <div>
                            <label className="label" htmlFor="fs-amount">Amount (₦)</label>
                            <input id="fs-amount" type="number" min="0" step="0.01" className="input" value={data.amount} onChange={e => setData('amount', e.target.value)} />
                        </div>
                        <button type="submit" disabled={processing} className="btn-primary">{processing ? 'Saving…' : 'Add'}</button>
                        {(errors.fee_category_id || errors.class_id || errors.term_id || errors.amount) && (
                            <p className="text-xs text-red-600 sm:col-span-5">Please check the fields above.</p>
                        )}
                    </form>

                    <div className="card overflow-hidden">
                        {structures.length === 0 ? (
                            <EmptyState title="No fee structures yet" description="Add one above to start issuing invoices." />
                        ) : (
                            <table className="table">
                                <thead><tr><th>Category</th><th>{labels.class}</th><th>{labels.session}/{labels.term}</th><th className="text-right">Amount</th></tr></thead>
                                <tbody>
                                    {structures.map(s => (
                                        <tr key={s.id}>
                                            <td className="font-medium text-slate-800">{s.category?.name}</td>
                                            <td>{s.class?.name}</td>
                                            <td className="text-sm text-slate-500">{s.term?.academic_session?.name} — {s.term?.name}</td>
                                            <td className="text-right font-mono">{formatNaira(s.amount)}</td>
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
