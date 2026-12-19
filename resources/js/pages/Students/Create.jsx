import { Head, Link, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import StudentForm from '../../components/students/StudentForm'

const DEFAULTS = {
    first_name: '', last_name: '', middle_name: '',
    date_of_birth: '', gender: '', admission_date: new Date().toISOString().split('T')[0],
    class_id: '', stream_id: '',
    guardian_name: '', guardian_phone: '', guardian_email: '', guardian_relationship: '',
    address: '', external_registration_number: '', birth_certificate_number: '',
}

export default function StudentsCreate({ classes = [], streams = [] }) {
    const { data, setData, post, processing, errors } = useForm(DEFAULTS)

    const submit = (e) => {
        e.preventDefault()
        post('/admin/students')
    }

    return (
        <>
            <Head title="Enrol Student" />
            <AdminLayout title="Enrol Student">
                <form onSubmit={submit} className="max-w-4xl space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Enrol a new student</h2>
                            <p className="page-subtitle">Fill in the student's details to create their record.</p>
                        </div>
                        <div className="flex gap-3">
                            <Link href="/admin/students" className="btn-secondary">Cancel</Link>
                            <button type="submit" disabled={processing} className="btn-primary">
                                {processing ? 'Saving…' : 'Enrol Student'}
                            </button>
                        </div>
                    </div>

                    {errors.general && (
                        <div className="px-4 py-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-800">
                            {errors.general}
                        </div>
                    )}

                    <StudentForm
                        student={data}
                        classes={classes}
                        streams={streams}
                        onSubmit={setData}
                        processing={processing}
                        errors={errors}
                    />

                    <div className="flex justify-end gap-3 pb-6">
                        <Link href="/admin/students" className="btn-secondary">Cancel</Link>
                        <button type="submit" disabled={processing} className="btn-primary">
                            {processing ? 'Saving…' : 'Enrol Student'}
                        </button>
                    </div>
                </form>
            </AdminLayout>
        </>
    )
}
