import { Head, Link, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { Field, Input } from '../../components/ui'

export default function ClassesEdit({ class: cls, schoolLevels = [] }) {
    const { data, setData, put, processing, errors } = useForm({
        name:      cls.name,
        level:     cls.level ?? '',
        school_level_id: String(cls.school_level_id ?? ''),
        section: cls.section ?? (cls.schoolLevel?.code === 'secondary' ? '' : 'general'),
        capacity:  cls.capacity,
        is_active: cls.is_active,
    })

    const selectedLevel = schoolLevels.find((level) => String(level.id) === String(data.school_level_id))

    const submit = (e) => {
        e.preventDefault()
        put(`/admin/classes/${cls.id}`)
    }

    return (
        <>
            <Head title={`Edit ${cls.name}`} />
            <AdminLayout title="Edit Class">
                <form onSubmit={submit} className="max-w-lg space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Edit: {cls.name}</h2>
                        </div>
                        <div className="flex gap-3">
                            <Link href={`/admin/classes/${cls.id}`} className="btn-secondary">Cancel</Link>
                            <button type="submit" disabled={processing} className="btn-primary">
                                {processing ? 'Saving…' : 'Save Changes'}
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
                            <Input name="name" value={data.name} onChange={e => setData('name', e.target.value)} error={errors.name} />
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
                        <Field label="Level" error={errors.level}>
                            <Input name="level" value={data.level} onChange={e => setData('level', e.target.value)} placeholder="e.g. Junior Secondary" />
                        </Field>
                        <Field label="Capacity" error={errors.capacity} required>
                            <Input type="number" min={1} max={200} value={data.capacity} onChange={e => setData('capacity', e.target.value)} error={errors.capacity} />
                        </Field>
                        <label className="flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" checked={data.is_active} onChange={e => setData('is_active', e.target.checked)} className="w-4 h-4 rounded border-slate-300 text-blue-600" />
                            Active
                        </label>
                    </section>

                    <div className="flex justify-end gap-3 pb-6">
                        <Link href={`/admin/classes/${cls.id}`} className="btn-secondary">Cancel</Link>
                        <button type="submit" disabled={processing} className="btn-primary">
                            {processing ? 'Saving…' : 'Save Changes'}
                        </button>
                    </div>
                </form>
            </AdminLayout>
        </>
    )
}
