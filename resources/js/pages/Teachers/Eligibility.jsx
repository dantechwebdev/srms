import { Head, Link, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'

export default function TeacherEligibility({ teacher, levels, subjects, selectedLevels, selectedSubjectIds }) {
    const { data, setData, put, processing, errors } = useForm({
        levels: selectedLevels ?? [],
        subject_ids: selectedSubjectIds ?? [],
    })

    const hasLevel = id => data.levels.some(item => Number(item.school_level_id) === Number(id))
    const levelEntry = id => data.levels.find(item => Number(item.school_level_id) === Number(id))

    const toggleLevel = (level, checked) => {
        if (checked) {
            setData('levels', [...data.levels, { school_level_id: level.id, sections: level.code === 'secondary' ? [] : [] }])
        } else {
            setData('levels', data.levels.filter(item => Number(item.school_level_id) !== Number(level.id)))
        }
    }

    const toggleSection = (levelId, section, checked) => {
        setData('levels', data.levels.map(item => {
            if (Number(item.school_level_id) !== Number(levelId)) return item
            const sections = new Set(item.sections ?? [])
            checked ? sections.add(section) : sections.delete(section)
            return { ...item, sections: [...sections] }
        }))
    }

    const toggleSubject = (id, checked) => {
        const current = new Set(data.subject_ids.map(Number))
        checked ? current.add(Number(id)) : current.delete(Number(id))
        setData('subject_ids', [...current])
    }

    const submit = e => {
        e.preventDefault()
        put(`/admin/teachers/${teacher.id}/eligibility`)
    }

    return (
        <>
            <Head title={`Teaching eligibility · ${teacher.full_name}`} />
            <AdminLayout title="Teaching Eligibility">
                <form onSubmit={submit} className="max-w-4xl space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Teaching eligibility</h2>
                            <p className="page-subtitle">{teacher.full_name} · {teacher.employee_number}</p>
                        </div>
                        <div className="flex gap-3">
                            <Link href={`/admin/teachers/${teacher.id}`} className="btn-secondary">Cancel</Link>
                            <button disabled={processing} className="btn-primary">{processing ? 'Saving…' : 'Save eligibility'}</button>
                        </div>
                    </div>

                    <section className="card p-6 space-y-4">
                        <div>
                            <h3 className="font-semibold text-slate-900">School levels</h3>
                            <p className="text-sm text-slate-500 mt-1">Select every level this teacher is qualified and approved to teach. Secondary eligibility must specify Junior, Senior, or both.</p>
                        </div>
                        {levels.map(level => (
                            <div key={level.id} className="border border-slate-200 rounded-lg p-4 space-y-3">
                                <label className="flex items-center gap-3 font-medium text-slate-800">
                                    <input type="checkbox" checked={hasLevel(level.id)} onChange={e => toggleLevel(level, e.target.checked)} />
                                    {level.name}
                                </label>
                                {level.code === 'secondary' && hasLevel(level.id) && (
                                    <div className="flex flex-wrap gap-6 pl-7">
                                        {['junior', 'senior'].map(section => (
                                            <label key={section} className="flex items-center gap-2 text-sm text-slate-700 capitalize">
                                                <input type="checkbox" checked={(levelEntry(level.id)?.sections ?? []).includes(section)} onChange={e => toggleSection(level.id, section, e.target.checked)} />
                                                {section} Secondary
                                            </label>
                                        ))}
                                    </div>
                                )}
                            </div>
                        ))}
                        {errors.levels && <p className="form-error">{errors.levels}</p>}
                        {errors.eligibility && <p className="form-error">{errors.eligibility}</p>}
                    </section>

                    <section className="card p-6 space-y-4">
                        <div>
                            <h3 className="font-semibold text-slate-900">Subject qualifications</h3>
                            <p className="text-sm text-slate-500 mt-1">Select the subjects this teacher is approved to teach. Subject eligibility does not itself assign a class or session.</p>
                        </div>
                        <div className="grid sm:grid-cols-2 gap-3">
                            {subjects.map(subject => (
                                <label key={subject.id} className="flex items-start gap-3 rounded-lg border border-slate-200 p-3 text-sm">
                                    <input className="mt-0.5" type="checkbox" checked={data.subject_ids.map(Number).includes(Number(subject.id))} onChange={e => toggleSubject(subject.id, e.target.checked)} />
                                    <span>
                                        <span className="font-medium text-slate-800">{subject.name} <span className="text-slate-400">({subject.code})</span></span>
                                        <span className="block text-xs text-slate-500">{subject.section === 'junior' ? 'Junior Secondary' : subject.section === 'senior' ? 'Senior Secondary' : subject.section === 'general' ? subject.school_level_id : subject.section}</span>
                                    </span>
                                </label>
                            ))}
                        </div>
                        {errors.subject_ids && <p className="form-error">{errors.subject_ids}</p>}
                    </section>

                    <div className="flex justify-end gap-3 pb-6">
                        <Link href={`/admin/teachers/${teacher.id}`} className="btn-secondary">Cancel</Link>
                        <button disabled={processing} className="btn-primary">{processing ? 'Saving…' : 'Save eligibility'}</button>
                    </div>
                </form>
            </AdminLayout>
        </>
    )
}
