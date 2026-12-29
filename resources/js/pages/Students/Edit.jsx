import { Head, Link, useForm, usePage } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import StudentForm from '../../components/students/StudentForm'
import ImageUpload from '../../components/ImageUpload'

export default function StudentsEdit({ student, schoolLevels = [] }) {
    const { module: levelModule } = usePage().props
    const learner = levelModule?.learner_label ?? 'Learner'
    const learners = levelModule?.learner_label_plural ?? 'Learners'
    const { data, setData, put, processing, errors } = useForm({
        first_name:               student.first_name,
        last_name:                student.last_name,
        middle_name:              student.middle_name ?? '',
        date_of_birth:            student.date_of_birth,
        gender:                   student.gender,
        guardian_name:            student.guardian_name,
        guardian_phone:           student.guardian_phone,
        guardian_email:           student.guardian_email ?? '',
        guardian_relationship:    student.guardian_relationship,
        address:                  student.address ?? '',
        external_registration_number:             student.external_registration_number ?? '',
        birth_certificate_number: student.birth_certificate_number ?? '',
        status:                   student.status,
        medical_conditions: student.medical_conditions ?? '', allergies: student.allergies ?? '',
        medication_notes: student.medication_notes ?? '', blood_group: student.blood_group ?? '',
        emergency_contact_name: student.emergency_contact_name ?? '', emergency_contact_phone: student.emergency_contact_phone ?? '',
        previous_school: student.previous_school ?? '', authorized_pickup_persons: student.authorized_pickup_persons ?? [],
    })

    const submit = (e) => {
        e.preventDefault()
        put(`/admin/students/${student.id}`)
    }

    return (
        <>
            <Head title={`Edit — ${student.full_name}`} />
            <AdminLayout title={`Edit ${learner}`}>
                <form onSubmit={submit} className="max-w-4xl space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Edit: {student.full_name}</h2>
                            <p className="page-subtitle">Admission No. {student.admission_number}</p>
                        </div>
                        <div className="flex gap-3">
                            <Link href={`/admin/students/${student.id}`} className="btn-secondary">Cancel</Link>
                            <button type="submit" disabled={processing} className="btn-primary">
                                {processing ? 'Saving…' : 'Save Changes'}
                            </button>
                        </div>
                    </div>

                    <section className="card p-6">
                        <ImageUpload
                            label="Passport photo"
                            currentUrl={student.photo_url}
                            uploadUrl={`/students/${student.id}/photo`}
                            removeUrl={`/students/${student.id}/photo`}
                            initials={`${student.first_name[0]}${student.last_name[0]}`}
                        />
                    </section>

                    {errors.general && (
                        <div className="px-4 py-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-800">
                            {errors.general}
                        </div>
                    )}

                    <StudentForm
                        student={{ ...data, school_level: student.school_level }}
                        schoolLevels={schoolLevels}
                        isEdit
                        onSubmit={setData}
                        processing={processing}
                        errors={errors}
                    />

                    {/* Status */}
                    <section className="card p-6">
                        <h3 className="font-semibold text-slate-800 mb-4 pb-2 border-b border-slate-100">
                            Enrolment Status
                        </h3>
                        <div className="w-48">
                            <label className="label">Status</label>
                            <select
                                className="input"
                                value={data.status}
                                onChange={(e) => setData('status', e.target.value)}
                            >
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="transferred">Transferred</option>
                                <option value="graduated">Graduated</option>
                                <option value="suspended">Suspended</option>
                                <option value="archived">Archived</option>
                            </select>
                        </div>
                    </section>

                    <div className="flex justify-end gap-3 pb-6">
                        <Link href={`/admin/students/${student.id}`} className="btn-secondary">Cancel</Link>
                        <button type="submit" disabled={processing} className="btn-primary">
                            {processing ? 'Saving…' : 'Save Changes'}
                        </button>
                    </div>
                </form>
            </AdminLayout>
        </>
    )
}
