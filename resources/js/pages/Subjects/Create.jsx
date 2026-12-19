import { Head, Link, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import SubjectForm from '../../components/subjects/SubjectForm'

const DEFAULTS = {
    name: '', code: '', category: '', description: '',
    is_active: true, is_compulsory: false,
    pass_mark: 40, max_mark: 100, section: '',
}

export default function SubjectsCreate({ schoolLevels = [] }) {
    const { data, setData, post, processing, errors } = useForm({ ...DEFAULTS, school_level_id: schoolLevels[0]?.id?.toString() ?? '', section: schoolLevels[0]?.code === 'secondary' ? '' : 'general' })
    

    const submit = (e) => {
        e.preventDefault()
        post('/admin/subjects')
    }

    return (
        <>
            <Head title="New Subject" />
            <AdminLayout title="New Subject">
                <form onSubmit={submit} className="max-w-2xl space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Create a new subject</h2>
                            <p className="page-subtitle">Assign it to classes and teachers after creation.</p>
                        </div>
                        <div className="flex gap-3">
                            <Link href="/admin/subjects" className="btn-secondary">Cancel</Link>
                            <button type="submit" disabled={processing} className="btn-primary">
                                {processing ? 'Creating…' : 'Create Subject'}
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
                        <Link href="/admin/subjects" className="btn-secondary">Cancel</Link>
                        <button type="submit" disabled={processing} className="btn-primary">
                            {processing ? 'Creating…' : 'Create Subject'}
                        </button>
                    </div>
                </form>
            </AdminLayout>
        </>
    )
}
