import { Head, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { Field, Select, Input } from '../../components/ui'
import { useLearnerTerms } from '../../hooks/useLabels'

export default function PromotionsIndex({ classes }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const currentYear = new Date().getFullYear()

    const { data, setData, post, processing, errors } = useForm({
        from_class_id: '',
        to_class_id:   '',
        from_year:     currentYear,
        to_year:       currentYear + 1,
        remarks:       '',
    })

    const submit = e => { e.preventDefault(); post('/admin/promotions/bulk') }

    return (
        <>
            <Head title="Promotions" />
            <AdminLayout title="Promotions">
                <div className="max-w-xl space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">{learnerLabel} Promotions</h2>
                            <p className="page-subtitle">Promote an entire class to the next level at end of year.</p>
                        </div>
                        <a href="/admin/promotions/history?class_id=1" className="btn-secondary text-sm">
                            View History
                        </a>
                    </div>

                    {errors.general && (
                        <div className="px-4 py-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-800">
                            {errors.general}
                        </div>
                    )}

                    <form onSubmit={submit} className="card p-6 space-y-4">
                        <h3 className="font-semibold text-slate-800 pb-2 border-b border-slate-100">
                            Bulk Promotion
                        </h3>

                        <div className="grid grid-cols-2 gap-4">
                            <Field label="From class" error={errors.from_class_id} required>
                                <Select
                                    value={data.from_class_id}
                                    onChange={e => setData('from_class_id', e.target.value)}
                                    error={errors.from_class_id}
                                >
                                    <option value="">Select class…</option>
                                    {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                                </Select>
                            </Field>

                            <Field label="To class" error={errors.to_class_id} required>
                                <Select
                                    value={data.to_class_id}
                                    onChange={e => setData('to_class_id', e.target.value)}
                                    error={errors.to_class_id}
                                >
                                    <option value="">Select class…</option>
                                    {classes
                                        .filter(c => c.id !== Number(data.from_class_id))
                                        .map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                                </Select>
                            </Field>

                            <Field label="Academic year (from)" error={errors.from_year} required>
                                <Input
                                    type="number"
                                    min={2000}
                                    value={data.from_year}
                                    onChange={e => setData('from_year', e.target.value)}
                                    error={errors.from_year}
                                />
                            </Field>

                            <Field label="Academic year (to)" error={errors.to_year} required>
                                <Input
                                    type="number"
                                    min={2000}
                                    value={data.to_year}
                                    onChange={e => setData('to_year', e.target.value)}
                                    error={errors.to_year}
                                />
                            </Field>
                        </div>

                        <div>
                            <label className="label">Remarks (optional)</label>
                            <textarea
                                className="input resize-none"
                                rows={2}
                                value={data.remarks}
                                onChange={e => setData('remarks', e.target.value)}
                                placeholder="e.g. End of 2025 academic year promotion"
                            />
                        </div>

                        <div className="pt-2 border-t border-slate-100">
                            <div className="px-4 py-3 bg-amber-50 border border-amber-200 rounded-lg text-sm text-amber-800 mb-4">
                                This will promote <strong>all active {learnerTerms}</strong> in the selected class.
                                {learnerLabel} class assignments will be updated immediately.
                            </div>
                            <button
                                type="submit"
                                disabled={processing || !data.from_class_id || !data.to_class_id}
                                className="btn-primary"
                            >
                                {processing ? 'Promoting…' : `Promote All ${learnerLabels}`}
                            </button>
                        </div>
                    </form>
                </div>
            </AdminLayout>
        </>
    )
}
