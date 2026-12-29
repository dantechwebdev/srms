import { Head, Link, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import TeacherForm from '../../components/teachers/TeacherForm'
import ImageUpload from '../../components/ImageUpload'

export default function TeachersEdit({ teacher }) {
    const { data, setData, put, processing, errors } = useForm({
        first_name:     teacher.first_name,
        last_name:      teacher.last_name,
        middle_name:    teacher.middle_name ?? '',
        date_of_birth:  teacher.date_of_birth,
        gender:         teacher.gender,
        date_joined:    teacher.date_joined,
        phone:          teacher.phone,
        qualification:  teacher.qualification ?? '',
        specialization: teacher.specialization ?? '',
        emergency_contact_name: teacher.emergency_contact_name ?? '', emergency_contact_phone: teacher.emergency_contact_phone ?? '', next_of_kin: teacher.next_of_kin ?? '', years_of_experience: teacher.years_of_experience ?? '', employment_type: teacher.employment_type ?? '',
        external_registration_number:     teacher.external_registration_number ?? '',
        national_id:    teacher.national_id ?? '',
        address:        teacher.address ?? '',
        status:         teacher.status,
    })

    const submit = (e) => {
        e.preventDefault()
        put(`/admin/teachers/${teacher.id}`)
    }

    return (
        <>
            <Head title={`Edit — ${teacher.full_name}`} />
            <AdminLayout title="Edit Teacher">
                <form onSubmit={submit} className="max-w-4xl space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Edit: {teacher.full_name}</h2>
                            <p className="page-subtitle">Employee No. {teacher.employee_number}</p>
                        </div>
                        <div className="flex gap-3">
                            <Link href={`/admin/teachers/${teacher.id}`} className="btn-secondary">Cancel</Link>
                            <button type="submit" disabled={processing} className="btn-primary">
                                {processing ? 'Saving…' : 'Save Changes'}
                            </button>
                        </div>
                    </div>

                    <section className="card p-6">
                        <ImageUpload
                            label="Passport photo"
                            currentUrl={teacher.photo_url}
                            uploadUrl={`/teachers/${teacher.id}/photo`}
                            removeUrl={`/teachers/${teacher.id}/photo`}
                            initials={`${teacher.first_name[0]}${teacher.last_name[0]}`}
                        />
                    </section>

                    {errors.general && (
                        <div className="px-4 py-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-800">
                            {errors.general}
                        </div>
                    )}

                    <TeacherForm data={data} setData={setData} errors={errors} isEdit />

                    <div className="flex justify-end gap-3 pb-6">
                        <Link href={`/admin/teachers/${teacher.id}`} className="btn-secondary">Cancel</Link>
                        <button type="submit" disabled={processing} className="btn-primary">
                            {processing ? 'Saving…' : 'Save Changes'}
                        </button>
                    </div>
                </form>
            </AdminLayout>
        </>
    )
}
