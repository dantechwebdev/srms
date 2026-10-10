import { Head, Link, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { Field, Input, Select } from '../../components/ui'

export default function CreateSession({ classes }) {
    const { data, setData, post, processing, errors } = useForm({
        name: '', exam_type: '', term: '',
        year: new Date().getFullYear(), class_id: '',
        start_date: '', end_date: '',
    })

    const submit = e => { e.preventDefault(); post('/admin/results/sessions') }

    return (
        <>
            <Head title="New Exam Session" />
            <AdminLayout title="New Exam Session">
                <form onSubmit={submit} className="max-w-lg space-y-5">
                    <div className="page-header">
                        <h2 className="page-title">Create exam session</h2>
                        <div className="flex gap-3">
                            <Link href="/admin/results" className="btn-secondary">Cancel</Link>
                            <button type="submit" disabled={processing} className="btn-primary">
                                {processing ? 'Creating…' : 'Create Session'}
                            </button>
                        </div>
                    </div>

                    {errors.general && (
                        <div className="px-4 py-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-800">
                            {errors.general}
                        </div>
                    )}

                    <section className="card p-6 space-y-4">
                        <Field label="Session name" error={errors.name} required>
                            <Input
                                value={data.name}
                                onChange={e => setData('name', e.target.value)}
                                error={errors.name}
                                placeholder="e.g. JSS2 First Term Exam 2025"
                            />
                        </Field>
                        <div className="grid grid-cols-2 gap-4">
                            <Field label="Exam type" error={errors.exam_type} required>
                                <Select value={data.exam_type} onChange={e => setData('exam_type', e.target.value)} error={errors.exam_type}>
                                    <option value="">Select type…</option>
                                    <option value="opening">Opening Exam</option>
                                    <option value="mid_term">Mid-Term</option>
                                    <option value="end_term">End of Term</option>
                                    <option value="mock_exam">Mock Exam</option>
                                    <option value="continuous">Continuous Assessment</option>
                                </Select>
                            </Field>
                            <Field label="Term" error={errors.term} required>
                                <Select value={data.term} onChange={e => setData('term', e.target.value)} error={errors.term}>
                                    <option value="">Select term…</option>
                                    <option value="term_1">Term 1</option>
                                    <option value="term_2">Term 2</option>
                                    <option value="term_3">Term 3</option>
                                </Select>
                            </Field>
                            <Field label="Year" error={errors.year} required>
                                <Input type="number" min={2000} max={2100} value={data.year}
                                    onChange={e => setData('year', e.target.value)} error={errors.year} />
                            </Field>
                            <Field label="Class" error={errors.class_id} required>
                                <Select value={data.class_id} onChange={e => setData('class_id', e.target.value)} error={errors.class_id}>
                                    <option value="">Select class…</option>
                                    {classes.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                                </Select>
                            </Field>
                            <Field label="Start date">
                                <Input type="date" value={data.start_date} onChange={e => setData('start_date', e.target.value)} />
                            </Field>
                            <Field label="End date">
                                <Input type="date" value={data.end_date} onChange={e => setData('end_date', e.target.value)} />
                            </Field>
                        </div>
                    </section>

                    <div className="flex justify-end gap-3 pb-6">
                        <Link href="/admin/results" className="btn-secondary">Cancel</Link>
                        <button type="submit" disabled={processing} className="btn-primary">
                            {processing ? 'Creating…' : 'Create Session'}
                        </button>
                    </div>
                </form>
            </AdminLayout>
        </>
    )
}
