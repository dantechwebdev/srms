import { Head, Link, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import SubjectForm from '../../components/subjects/SubjectForm'

export default function SubjectsEdit({ subject, schoolLevels = [] }) {
    const { data, setData, put, processing, errors } = useForm({
        name:          subject.name,
        code:          subject.code,
        school_level_id: String(subject.school_level_id ?? ''),
        section: subject.section ?? '',
        category:      subject.category,
        description:   subject.description ?? '',
        is_active:     subject.is_active,
        is_compulsory: subject.is_compulsory,
        pass_mark:     subject.pass_mark,
        max_mark:      subject.max_mark,
    })

    const submit = (e) => {
        e.preventDefault()
        put(`/admin/subjects/${subject.id}`)
    }

    return (
        <>
            <Head title={`Edit ${subject.name}`} />
            <AdminLayout title="Edit Subject">
                <form onSubmit={submit} className="max-w-2xl space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Edit: {subject.name}</h2>
                            <p className="page-subtitle">
                                <code className="text-xs bg-slate-100 text-slate-600 px-1.5 py-0.5 rounded font-mono">
                                    {subject.code}
                                </code>
                            </p>
                        </div>
                        <div className="flex gap-3">
                            <Link href={`/admin/subjects/${subject.id}`} className="btn-secondary">Cancel</Link>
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

                    <SubjectForm data={data} setData={setData} errors={errors} schoolLevels={schoolLevels} />

                    <div className="flex justify-end gap-3 pb-6">
                        <Link href={`/admin/subjects/${subject.id}`} className="btn-secondary">Cancel</Link>
                        <button type="submit" disabled={processing} className="btn-primary">
                            {processing ? 'Saving…' : 'Save Changes'}
                        </button>
                    </div>
                </form>
            </AdminLayout>
        </>
    )
}
