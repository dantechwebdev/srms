import { Head, Link, useForm, usePage } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import StudentForm from '../../components/students/StudentForm'

const DEFAULTS = {
    first_name: '', last_name: '', middle_name: '',
    date_of_birth: '', gender: '', admission_date: new Date().toISOString().split('T')[0],
    school_level_id: '',
    guardian_name: '', guardian_phone: '', guardian_email: '', guardian_relationship: '',
    address: '', external_registration_number: '', birth_certificate_number: '',
    medical_conditions: '', allergies: '', medication_notes: '', blood_group: '',
    emergency_contact_name: '', emergency_contact_phone: '', previous_school: '', authorized_pickup_persons: [], status: 'active',
}

export default function StudentsCreate({ schoolLevels = [] }) {
    const { module: levelModule } = usePage().props
    const learner = levelModule?.learner_label ?? 'Learner'
    const learnerTerm = levelModule?.learner_term ?? 'learner'
    const { data, setData, post, processing, errors } = useForm({ ...DEFAULTS, school_level_id: levelModule?.id ?? '' })

    const submit = (e) => {
        e.preventDefault()
        post('/admin/students')
    }

    return (
        <>
            <Head title={`Enrol ${learner}`} />
            <AdminLayout title={`Enrol ${learner}`}>
                <form onSubmit={submit} className="max-w-4xl space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Enrol a new {learnerTerm}</h2>
                            <p className="page-subtitle">Fill in the {learnerTerm}'s details to create their record.</p>
                        </div>
                        <div className="flex gap-3">
                            <Link href="/admin/students" className="btn-secondary">Cancel</Link>
                            <button type="submit" disabled={processing} className="btn-primary">
                                {processing ? 'Saving…' : `Enrol ${learner}`}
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
                        schoolLevels={schoolLevels}
                        onSubmit={setData}
                        processing={processing}
                        errors={errors}
                    />

                    <div className="flex justify-end gap-3 pb-6">
                        <Link href="/admin/students" className="btn-secondary">Cancel</Link>
                        <button type="submit" disabled={processing} className="btn-primary">
                            {processing ? 'Saving…' : `Enrol ${learner}`}
                        </button>
                    </div>
                </form>
            </AdminLayout>
        </>
    )
}
