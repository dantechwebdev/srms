import { Head, Link, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import StudentForm from '../../components/students/StudentForm'

const DEFAULTS = {
    first_name: '', last_name: '', middle_name: '',
    date_of_birth: '', gender: '', admission_date: new Date().toISOString().split('T')[0],
    class_id: '', stream_id: '',
    guardian_name: '', guardian_phone: '', guardian_email: '', guardian_relationship: '',
    address: '', external_registration_number: '', birth_certificate_number: '',
    email: '', password: '',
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

                    {/* Optional portal account */}
                    <section className="card p-6">
                        <h3 className="font-semibold text-slate-800 mb-1">Student Portal Access</h3>
                        <p className="text-sm text-slate-500 mb-4">
                            Optional. Create a login so the student can view their results online.
                        </p>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label className="label">Email address</label>
                                <input
                                    type="email"
                                    className={`input ${errors.email ? 'input-error' : ''}`}
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    placeholder="student@school.edu.ng"
                                />
                                {errors.email && <p className="form-error">{errors.email}</p>}
                            </div>
                            <div>
                                <label className="label">Initial password</label>
                                <input
                                    type="password"
                                    className={`input ${errors.password ? 'input-error' : ''}`}
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    placeholder="Min 8 characters"
                                />
                                {errors.password && <p className="form-error">{errors.password}</p>}
                            </div>
                        </div>
                    </section>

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
