import { Head, Link, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { Field, Input } from '../../components/ui'

export default function ClassesCreate({ schoolLevels = [] }) {
    const { data, setData, post, processing, errors } = useForm({
        name: '', level: '', school_level_id: schoolLevels[0]?.id?.toString() ?? '', section: schoolLevels[0]?.code === 'secondary' ? '' : 'general', capacity: 40, is_active: true,
    })

    const selectedLevel = schoolLevels.find((level) => String(level.id) === String(data.school_level_id))

    const submit = (e) => {
        e.preventDefault()
        post('/admin/classes')
    }

    return (
        <>
            <Head title="Create Class" />
            <AdminLayout title="Create Class">
                <form onSubmit={submit} className="max-w-lg space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Create a new class</h2>
                            <p className="page-subtitle">Add streams after creating the class.</p>
                        </div>
                        <div className="flex gap-3">
                            <Link href="/admin/classes" className="btn-secondary">Cancel</Link>
                            <button type="submit" disabled={processing} className="btn-primary">
                                {processing ? 'Creating…' : 'Create Class'}
                            </button>
                        </div>
                    </div>

                    {errors.general && (
                        <div className="px-4 py-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-800">
                            {errors.general}
                        </div>
                    )}

                    <section className="card p-6 space-y-4">
                        <Field label="Class name" error={errors.name} required>
                            <Input
                                name="name"
                                value={data.name}
                                onChange={e => setData('name', e.target.value)}
                                error={errors.name}
                                placeholder="e.g. JSS1, Primary 5, SS2"
                                autoFocus
                            />
                        </Field>

                        <Field label="School level" error={errors.school_level_id} required>
                            <select
                                className={`input ${errors.school_level_id ? 'input-error' : ''}`}
                                value={data.school_level_id}
                                onChange={(e) => {
                                    setData('school_level_id', e.target.value)
                                    const nextLevel = schoolLevels.find((level) => String(level.id) === e.target.value)
                                    setData('section', nextLevel?.code === 'secondary' ? '' : 'general')
                                }}
                            >
                                <option value="">Choose a level</option>
                                {schoolLevels.map((level) => (
                                    <option key={level.id} value={level.id}>{level.name}</option>
                                ))}
                            </select>
                        </Field>

                        {selectedLevel?.code === 'secondary' && (
                            <Field label="Secondary section" error={errors.section} required>
                                <select
                                    className={`input ${errors.section ? 'input-error' : ''}`}
                                    value={data.section}
                                    onChange={(e) => setData('section', e.target.value)}
                                >
                                    <option value="">Choose Junior or Senior</option>
                                    <option value="junior">Junior Secondary</option>
                                    <option value="senior">Senior Secondary</option>
                                </select>
                            </Field>
                        )}

                        <Field label="Level / Year group" error={errors.level}>
                            <Input
                                name="level"
                                value={data.level}
                                onChange={e => setData('level', e.target.value)}
                                placeholder="e.g. Junior Secondary (optional)"
                            />
                        </Field>

                        <Field label="Capacity" error={errors.capacity} required>
                            <Input
                                type="number"
                                name="capacity"
                                min={1}
                                max={200}
                                value={data.capacity}
                                onChange={e => setData('capacity', e.target.value)}
                                error={errors.capacity}
                            />
                        </Field>

                        <label className="flex items-center gap-2 text-sm text-slate-700">
                            <input
                                type="checkbox"
                                checked={data.is_active}
                                onChange={e => setData('is_active', e.target.checked)}
                                className="w-4 h-4 rounded border-slate-300 text-blue-600"
                            />
                            Active (visible and available for enrolment)
                        </label>
                    </section>

                    <div className="flex justify-end gap-3 pb-6">
                        <Link href="/admin/classes" className="btn-secondary">Cancel</Link>
                        <button type="submit" disabled={processing} className="btn-primary">
                            {processing ? 'Creating…' : 'Create Class'}
                        </button>
                    </div>
                </form>
            </AdminLayout>
        </>
    )
}
