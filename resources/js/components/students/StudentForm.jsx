import { useForm } from '@inertiajs/react'
import { Field, Input, Select } from '../../components/ui'

const RELATIONSHIPS = ['Father', 'Mother', 'Guardian', 'Uncle', 'Aunt', 'Grandparent', 'Other']

export default function StudentForm({ student, schoolLevels = [], isEdit = false, onSubmit, processing, errors }) {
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

            {/* School-level allocation */}
            <section className="card p-6">
                <h3 className="font-semibold text-slate-800 mb-2 pb-2 border-b border-slate-100">
                    School-level Allocation
                </h3>
                {isEdit ? (
                    <div>
                        <p className="text-sm font-medium text-slate-800">{student.school_level?.name ?? 'Level not assigned'}</p>
                        <p className="mt-1 text-xs text-slate-500">
                            Class and stream placement are managed by the assigned Level Admin. School-level transfers follow the approval workflow.
                        </p>
                    </div>
                ) : (
                    <Field label="School level" error={errors?.school_level_id} required>
                        <Select
                            name="school_level_id"
                            value={student.school_level_id ?? ''}
                            onChange={(e) => onSubmit('school_level_id', e.target.value)}
                            error={errors?.school_level_id}
                        >
                            <option value="">Choose a school level</option>
                            {schoolLevels.map((level) => (
                                <option key={level.id} value={level.id}>{level.name}</option>
                            ))}
                        </Select>
                    </Field>
                )}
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
