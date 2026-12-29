import { Head, Link, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import TeacherForm from '../../components/teachers/TeacherForm'

const DEFAULTS = {
    first_name: '', last_name: '', middle_name: '',
    date_of_birth: '', gender: '', date_joined: new Date().toISOString().split('T')[0],
    phone: '', email: '', password: '',
    qualification: '', specialization: '',
        emergency_contact_name: '', emergency_contact_phone: '', next_of_kin: '', years_of_experience: '', employment_type: '',
    external_registration_number: '', national_id: '', address: '',
}

export default function TeachersCreate() {
    const { data, setData, post, processing, errors } = useForm(DEFAULTS)

    const submit = (e) => {
        e.preventDefault()
        post('/admin/teachers')
    }

    return (
        <>
            <Head title="Add Teacher" />
            <AdminLayout title="Add Teacher">
                <form onSubmit={submit} className="max-w-4xl space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Register a new teacher</h2>
                            <p className="page-subtitle">A portal login will be created automatically using the email provided.</p>
                        </div>
                        <div className="flex gap-3">
                            <Link href="/admin/teachers" className="btn-secondary">Cancel</Link>
                            <button type="submit" disabled={processing} className="btn-primary">
                                {processing ? 'Saving…' : 'Register Teacher'}
                            </button>
                        </div>
                    </div>

                    {errors.general && (
                        <div className="px-4 py-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-800">
                            {errors.general}
                        </div>
                    )}

                    <TeacherForm data={data} setData={setData} errors={errors} />

                    {/* Initial password */}
                    <section className="card p-6">
                        <h3 className="font-semibold text-slate-800 mb-1">Initial Portal Password</h3>
                        <p className="text-sm text-slate-500 mb-4">
                            Leave blank to auto-generate. The teacher will be required to change it on first login.
                        </p>
                        <div className="w-72">
                            <label className="label">Password</label>
                            <input
                                type="password"
                                className={`input ${errors.password ? 'input-error' : ''}`}
                                value={data.password}
                                onChange={e => setData('password', e.target.value)}
                                placeholder="Min 8 characters (optional)"
                            />
                            {errors.password && <p className="form-error">{errors.password}</p>}
                        </div>
                    </section>

                    <div className="flex justify-end gap-3 pb-6">
                        <Link href="/admin/teachers" className="btn-secondary">Cancel</Link>
                        <button type="submit" disabled={processing} className="btn-primary">
                            {processing ? 'Saving…' : 'Register Teacher'}
                        </button>
                    </div>
                </form>
            </AdminLayout>
        </>
    )
}
