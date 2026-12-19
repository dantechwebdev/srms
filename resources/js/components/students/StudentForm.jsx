import { useForm } from '@inertiajs/react'
import { Field, Input, Select } from '../../components/ui'

const RELATIONSHIPS = ['Father', 'Mother', 'Guardian', 'Uncle', 'Aunt', 'Grandparent', 'Other']

export default function StudentForm({ student, classes = [], streams = [], onSubmit, processing, errors }) {
    return (
        <div className="space-y-6">
            {/* Personal Details */}
            <section className="card p-6">
                <h3 className="font-semibold text-slate-800 mb-4 pb-2 border-b border-slate-100">
                    Personal Details
                </h3>
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    <Field label="First name" error={errors?.first_name} required>
                        <Input
                            name="first_name"
                            value={student.first_name}
                            onChange={(e) => onSubmit('first_name', e.target.value)}
                            error={errors?.first_name}
                            placeholder="John"
                        />
                    </Field>

                    <Field label="Middle name" error={errors?.middle_name}>
                        <Input
                            name="middle_name"
                            value={student.middle_name ?? ''}
                            onChange={(e) => onSubmit('middle_name', e.target.value)}
                            placeholder="Optional"
                        />
                    </Field>

                    <Field label="Last name" error={errors?.last_name} required>
                        <Input
                            name="last_name"
                            value={student.last_name}
                            onChange={(e) => onSubmit('last_name', e.target.value)}
                            error={errors?.last_name}
                            placeholder="Doe"
                        />
                    </Field>

                    <Field label="Date of birth" error={errors?.date_of_birth} required>
                        <Input
                            type="date"
                            name="date_of_birth"
                            value={student.date_of_birth}
                            onChange={(e) => onSubmit('date_of_birth', e.target.value)}
                            error={errors?.date_of_birth}
                        />
                    </Field>

                    <Field label="Gender" error={errors?.gender} required>
                        <Select
                            name="gender"
                            value={student.gender}
                            onChange={(e) => onSubmit('gender', e.target.value)}
                            error={errors?.gender}
                        >
                            <option value="">Select gender</option>
                            <option value="male">Male</option>
                            <option value="female">Female</option>
                            <option value="other">Other</option>
                        </Select>
                    </Field>

                    <Field label="Admission date" error={errors?.admission_date} required>
                        <Input
                            type="date"
                            name="admission_date"
                            value={student.admission_date}
                            onChange={(e) => onSubmit('admission_date', e.target.value)}
                            error={errors?.admission_date}
                        />
                    </Field>
                </div>
            </section>

            {/* Class Assignment */}
            <section className="card p-6">
                <h3 className="font-semibold text-slate-800 mb-4 pb-2 border-b border-slate-100">
                    Class Assignment
                </h3>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <Field label="Class" error={errors?.class_id}>
                        <Select
                            name="class_id"
                            value={student.class_id ?? ''}
                            onChange={(e) => onSubmit('class_id', e.target.value)}
                        >
                            <option value="">— No class assigned —</option>
                            {classes.map((c) => (
                                <option key={c.id} value={c.id}>{c.name}</option>
                            ))}
                        </Select>
                    </Field>

                    <Field label="Stream" error={errors?.stream_id}>
                        <Select
                            name="stream_id"
                            value={student.stream_id ?? ''}
                            onChange={(e) => onSubmit('stream_id', e.target.value)}
                        >
                            <option value="">— No stream assigned —</option>
                            {streams
                                .filter((s) => !student.class_id || s.class_id === Number(student.class_id))
                                .map((s) => (
                                    <option key={s.id} value={s.id}>{s.name}</option>
                                ))}
                        </Select>
                    </Field>
                </div>
            </section>

            {/* Guardian Information */}
            <section className="card p-6">
                <h3 className="font-semibold text-slate-800 mb-4 pb-2 border-b border-slate-100">
                    Guardian / Parent
                </h3>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <Field label="Guardian name" error={errors?.guardian_name} required>
                        <Input
                            name="guardian_name"
                            value={student.guardian_name}
                            onChange={(e) => onSubmit('guardian_name', e.target.value)}
                            error={errors?.guardian_name}
                            placeholder="Full name"
                        />
                    </Field>

                    <Field label="Relationship" error={errors?.guardian_relationship} required>
                        <Select
                            name="guardian_relationship"
                            value={student.guardian_relationship}
                            onChange={(e) => onSubmit('guardian_relationship', e.target.value)}
                            error={errors?.guardian_relationship}
                        >
                            <option value="">Select relationship</option>
                            {RELATIONSHIPS.map((r) => (
                                <option key={r} value={r}>{r}</option>
                            ))}
                        </Select>
                    </Field>

                    <Field label="Phone number" error={errors?.guardian_phone} required>
                        <Input
                            name="guardian_phone"
                            value={student.guardian_phone}
                            onChange={(e) => onSubmit('guardian_phone', e.target.value)}
                            error={errors?.guardian_phone}
                            placeholder="+254 700 000 000"
                        />
                    </Field>

                    <Field label="Email (optional)" error={errors?.guardian_email}>
                        <Input
                            type="email"
                            name="guardian_email"
                            value={student.guardian_email ?? ''}
                            onChange={(e) => onSubmit('guardian_email', e.target.value)}
                            placeholder="guardian@example.com"
                        />
                    </Field>

                    <Field label="Home address" error={errors?.address} className="sm:col-span-2">
                        <Input
                            name="address"
                            value={student.address ?? ''}
                            onChange={(e) => onSubmit('address', e.target.value)}
                            placeholder="P.O. Box or physical address"
                        />
                    </Field>
                </div>
            </section>

            {/* Identifiers */}
            <section className="card p-6">
                <h3 className="font-semibold text-slate-800 mb-4 pb-2 border-b border-slate-100">
                    Identification Numbers
                </h3>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <Field label="External Registration Number" error={errors?.external_registration_number}>
                        <Input
                            name="external_registration_number"
                            value={student.external_registration_number ?? ''}
                            onChange={(e) => onSubmit('external_registration_number', e.target.value)}
                            placeholder="National registration number"
                        />
                    </Field>

                    <Field label="Birth Certificate Number" error={errors?.birth_certificate_number}>
                        <Input
                            name="birth_certificate_number"
                            value={student.birth_certificate_number ?? ''}
                            onChange={(e) => onSubmit('birth_certificate_number', e.target.value)}
                        />
                    </Field>
                </div>
            </section>
        </div>
    )
}
