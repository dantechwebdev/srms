import { Head, Link, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { formatNaira } from '../../hooks/useCurrency'

const STATUS_CLS = {
    paid: 'badge-green', partially_paid: 'badge-blue', unpaid: 'badge-gray',
    overdue: 'badge-red', cancelled: 'badge-gray',
}

export default function InvoiceShow({ invoice }) {
    const [voiding, setVoiding] = useState(null)
    const [showWaiver, setShowWaiver] = useState(false)
    const [reminding, setReminding] = useState(false)
    const canRemind = Number(invoice.balance) > 0 && !['paid', 'cancelled'].includes(invoice.status)

    const sendReminder = () => {
        if (!window.confirm(`Email a fee reminder for invoice ${invoice.invoice_number} (balance ${formatNaira(invoice.balance)}) to the guardian contact email?`)) return
        router.post(`/admin/fees/invoices/${invoice.id}/remind`, {}, {
            preserveScroll: true,
            onStart: () => setReminding(true),
            onFinish: () => setReminding(false),
        })
    }

    const paymentForm = useForm({ invoice_id: invoice.id, amount: '', channel: 'cash', gateway_reference: '', paid_on: new Date().toISOString().split('T')[0], notes: '' })
    const waiverForm  = useForm({ amount: '', reason_type: 'discount', reason: '' })
    const voidForm    = useForm({ reason: '' })

    const submitPayment = (e) => { e.preventDefault(); paymentForm.post('/admin/fees/payments', { preserveScroll: true, onSuccess: () => paymentForm.reset('amount', 'gateway_reference', 'notes') }) }
    const submitWaiver   = (e) => { e.preventDefault(); waiverForm.post(`/admin/fees/invoices/${invoice.id}/waiver`, { preserveScroll: true, onSuccess: () => { waiverForm.reset(); setShowWaiver(false) } }) }
    const submitVoid     = (e) => {
        e.preventDefault()
        voidForm.post(`/admin/fees/payments/${voiding.id}/void`, { preserveScroll: true, onSuccess: () => { voidForm.reset(); setVoiding(null) } })
    }

    return (
        <>
            <Head title={`Invoice ${invoice.invoice_number}`} />
            <AdminLayout title="Invoice">
                <div className="space-y-5 max-w-4xl">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title font-mono">{invoice.invoice_number}</h2>
                            <p className="page-subtitle">
                                {invoice.student?.full_name} · {invoice.term?.academic_session?.name} — {invoice.term?.name}
                            </p>
                        </div>
                        <div className="flex flex-col items-end gap-2">
                            <span className={`${STATUS_CLS[invoice.status] ?? 'badge-gray'} capitalize`}>{invoice.status.replace('_', ' ')}</span>
                            {canRemind && (
                                <button type="button" onClick={sendReminder} disabled={reminding} className="btn-secondary">
                                    {reminding ? 'Sending…' : 'Send fee reminder'}
                                </button>
                            )}
                            {invoice.last_reminded_at && (
                                <p className="text-xs text-slate-400">
                                    Last reminded {new Date(invoice.last_reminded_at).toLocaleString('en-NG', { dateStyle: 'medium', timeStyle: 'short' })}
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="card p-5 grid grid-cols-3 gap-4 text-sm">
                        <div><p className="text-xs text-slate-400">Total</p><p className="font-mono text-lg font-semibold">{formatNaira(invoice.total_amount)}</p></div>
                        <div><p className="text-xs text-slate-400">Paid</p><p className="font-mono text-lg font-semibold text-green-700">{formatNaira(invoice.amount_paid)}</p></div>
                        <div><p className="text-xs text-slate-400">Balance</p><p className="font-mono text-lg font-semibold text-red-600">{formatNaira(invoice.balance)}</p></div>
                    </div>

                    <div className="card overflow-hidden">
                        <div className="px-5 py-3 bg-slate-50 border-b border-slate-200 font-semibold text-sm text-slate-800">Items</div>
                        <table className="table">
                            <thead><tr><th>Description</th><th className="text-right">Amount</th></tr></thead>
                            <tbody>
                                {invoice.items.map(item => (
                                    <tr key={item.id}><td>{item.description}</td><td className="text-right font-mono">{formatNaira(item.amount)}</td></tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <div className="card overflow-hidden">
                        <div className="px-5 py-3 bg-slate-50 border-b border-slate-200 font-semibold text-sm text-slate-800">Payments</div>
                        {invoice.payments.length === 0 ? (
                            <p className="px-5 py-4 text-sm text-slate-500">No payments recorded yet.</p>
                        ) : (
                            <table className="table">
                                <thead><tr><th>Reference</th><th>Date</th><th>Channel</th><th className="text-right">Amount</th><th>Recorded by</th><th /></tr></thead>
                                <tbody>
                                    {invoice.payments.map(p => (
                                        <tr key={p.id}>
                                            <td className="font-mono text-xs">{p.payment_reference}</td>
                                            <td className="text-sm">{p.paid_on}</td>
                                            <td className="text-sm capitalize">{p.channel.replace('_', ' ')}</td>
                                            <td className="text-right font-mono">{formatNaira(p.amount)}</td>
                                            <td className="text-sm text-slate-500">{p.recorded_by?.name ?? '—'}</td>
                                            <td className="text-right"><button className="text-xs text-red-600 hover:underline" onClick={() => setVoiding(p)}>Void</button></td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                        <form onSubmit={submitPayment} className="p-5 border-t border-slate-100 grid sm:grid-cols-5 gap-3 items-end">
                            <div><label className="label">Amount (₦)</label><input type="number" min="0.01" step="0.01" className="input" value={paymentForm.data.amount} onChange={e => paymentForm.setData('amount', e.target.value)} /></div>
                            <div>
                                <label className="label">Channel</label>
                                <select className="input" value={paymentForm.data.channel} onChange={e => paymentForm.setData('channel', e.target.value)}>
                                    {['cash', 'bank_transfer', 'card', 'online', 'other'].map(c => <option key={c} value={c}>{c.replace('_', ' ')}</option>)}
                                </select>
                            </div>
                            <div><label className="label">Date paid</label><input type="date" className="input" value={paymentForm.data.paid_on} onChange={e => paymentForm.setData('paid_on', e.target.value)} /></div>
                            <div><label className="label">Reference (optional)</label><input className="input" value={paymentForm.data.gateway_reference} onChange={e => paymentForm.setData('gateway_reference', e.target.value)} /></div>
                            <button type="submit" disabled={paymentForm.processing} className="btn-primary">{paymentForm.processing ? 'Saving…' : 'Record Payment'}</button>
                            {paymentForm.errors.general && <p className="text-xs text-red-600 sm:col-span-5">{paymentForm.errors.general}</p>}
                        </form>
                    </div>

                    <div className="card overflow-hidden">
                        <div className="flex items-center justify-between px-5 py-3 bg-slate-50 border-b border-slate-200">
                            <span className="font-semibold text-sm text-slate-800">Waivers</span>
                            {!showWaiver && <button className="text-sm text-blue-700 hover:underline" onClick={() => setShowWaiver(true)}>Apply waiver</button>}
                        </div>
                        {invoice.waivers.length === 0 && !showWaiver && <p className="px-5 py-4 text-sm text-slate-500">No waivers applied.</p>}
                        {invoice.waivers.map(w => (
                            <div key={w.id} className="px-5 py-3 border-b border-slate-100 text-sm flex justify-between">
                                <span className="capitalize">{w.reason_type.replace('_', ' ')} — {w.reason || 'no reason given'}</span>
                                <span className="font-mono">{formatNaira(w.amount)}</span>
                            </div>
                        ))}
                        {showWaiver && (
                            <form onSubmit={submitWaiver} className="p-5 grid sm:grid-cols-4 gap-3 items-end">
                                <div><label className="label">Amount (₦)</label><input type="number" min="0.01" step="0.01" className="input" value={waiverForm.data.amount} onChange={e => waiverForm.setData('amount', e.target.value)} /></div>
                                <div>
                                    <label className="label">Reason type</label>
                                    <select className="input" value={waiverForm.data.reason_type} onChange={e => waiverForm.setData('reason_type', e.target.value)}>
                                        {['scholarship', 'discount', 'staff_ward', 'hardship', 'other'].map(r => <option key={r} value={r}>{r.replace('_', ' ')}</option>)}
                                    </select>
                                </div>
                                <div><label className="label">Reason (optional)</label><input className="input" value={waiverForm.data.reason} onChange={e => waiverForm.setData('reason', e.target.value)} /></div>
                                <div className="flex gap-2">
                                    <button type="button" className="btn-secondary" onClick={() => setShowWaiver(false)}>Cancel</button>
                                    <button type="submit" disabled={waiverForm.processing} className="btn-primary">{waiverForm.processing ? 'Saving…' : 'Apply'}</button>
                                </div>
                                {waiverForm.errors.general && <p className="text-xs text-red-600 sm:col-span-4">{waiverForm.errors.general}</p>}
                            </form>
                        )}
                    </div>
                </div>

                {voiding && (
                    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
                        <form onSubmit={submitVoid} className="card w-full max-w-md p-6 shadow-lg space-y-4">
                            <div>
                                <h3 className="text-base font-semibold text-slate-900 mb-1">Void payment</h3>
                                <p className="text-sm text-slate-600">
                                    Void payment <span className="font-mono">{voiding.payment_reference}</span> of {formatNaira(voiding.amount)}?
                                    This cannot be undone.
                                </p>
                            </div>
                            <div>
                                <label className="label" htmlFor="void-reason">Reason (required)</label>
                                <input
                                    id="void-reason"
                                    autoFocus
                                    className="input"
                                    value={voidForm.data.reason}
                                    onChange={e => voidForm.setData('reason', e.target.value)}
                                    placeholder="e.g. entered against the wrong invoice"
                                />
                                {voidForm.errors.reason && <p className="text-xs text-red-600 mt-1">{voidForm.errors.reason}</p>}
                                {voidForm.errors.general && <p className="text-xs text-red-600 mt-1">{voidForm.errors.general}</p>}
                            </div>
                            <div className="flex gap-3 justify-end">
                                <button type="button" className="btn-secondary" onClick={() => { voidForm.reset(); voidForm.clearErrors(); setVoiding(null) }}>Cancel</button>
                                <button type="submit" disabled={voidForm.processing || !voidForm.data.reason.trim()} className="btn-danger">
                                    {voidForm.processing ? 'Voiding…' : 'Void payment'}
                                </button>
                            </div>
                        </form>
                    </div>
                )}
            </AdminLayout>
        </>
    )
}
