import { Field, Input, Select } from '../../components/ui'

const QUALIFICATIONS = ['B.Ed', 'B.Sc', 'BA', 'B.Com', 'M.Ed', 'M.Sc', 'MA', 'PhD', 'Diploma', 'Certificate', 'Other']

export default function TeacherForm({ data, setData, errors, isEdit = false }) {
    return (
        <div className="space-y-6">
            {/* Personal Details */}
            <section className="card p-6">
                <h3 className="font-semibold text-slate-800 mb-4 pb-2 border-b border-slate-100">Personal Details</h3>
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    <Field label="First name" error={errors?.first_name} required>
                        <Input name="first_name" value={data.first_name} onChange={e => setData('first_name', e.target.value)} error={errors?.first_name} placeholder="Jane" />
                    </Field>
                    <Field label="Middle name" error={errors?.middle_name}>
                        <Input name="middle_name" value={data.middle_name ?? ''} onChange={e => setData('middle_name', e.target.value)} placeholder="Optional" />
                    </Field>
                    <Field label="Last name" error={errors?.last_name} required>
                        <Input name="last_name" value={data.last_name} onChange={e => setData('last_name', e.target.value)} error={errors?.last_name} placeholder="Doe" />
                    </Field>
                    <Field label="Date of birth" error={errors?.date_of_birth} required>
                        <Input type="date" name="date_of_birth" value={data.date_of_birth} onChange={e => setData('date_of_birth', e.target.value)} error={errors?.date_of_birth} />
                    </Field>
                    <Field label="Gender" error={errors?.gender} required>
                        <Select name="gender" value={data.gender} onChange={e => setData('gender', e.target.value)} error={errors?.gender}>
                            <option value="">Select gender</option>
                            <option value="male">Male</option>
                            <option value="female">Female</option>
                            <option value="other">Other</option>
                        </Select>
                    </Field>
                    <Field label="Date joined" error={errors?.date_joined} required>
                        <Input type="date" name="date_joined" value={data.date_joined} onChange={e => setData('date_joined', e.target.value)} error={errors?.date_joined} />
                    </Field>
                </div>
            </section>

            {/* Contact */}
            <section className="card p-6">
                <h3 className="font-semibold text-slate-800 mb-4 pb-2 border-b border-slate-100">Contact Information</h3>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <Field label="Phone number" error={errors?.phone} required>
                        <Input name="phone" value={data.phone} onChange={e => setData('phone', e.target.value)} error={errors?.phone} placeholder="+254 700 000 000" />
                    </Field>
                    {!isEdit && (
                        <Field label="Email address" error={errors?.email} required>
                            <Input type="email" name="email" value={data.email} onChange={e => setData('email', e.target.value)} error={errors?.email} placeholder="teacher@school.edu.ng" />
                        </Field>
                    )}
                    <Field label="Home address" error={errors?.address}>
                        <Input name="address" value={data.address ?? ''} onChange={e => setData('address', e.target.value)} placeholder="P.O. Box or physical address" />
                    </Field>
                </div>
            </section>

            {/* Professional */}
            <section className="card p-6">
                <h3 className="font-semibold text-slate-800 mb-4 pb-2 border-b border-slate-100">Professional Details</h3>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <Field label="Qualification" error={errors?.qualification}>
                        <Select name="qualification" value={data.qualification ?? ''} onChange={e => setData('qualification', e.target.value)}>
                            <option value="">Select qualification</option>
                            {QUALIFICATIONS.map(q => <option key={q} value={q}>{q}</option>)}
                        </Select>
                    </Field>
                    <Field label="Specialization / Subject Area" error={errors?.specialization}>
                        <Input name="specialization" value={data.specialization ?? ''} onChange={e => setData('specialization', e.target.value)} placeholder="e.g. Mathematics, English" />
                    </Field>
                    <Field label="External Registration Number" error={errors?.external_registration_number}>
                        <Input name="external_registration_number" value={data.external_registration_number ?? ''} onChange={e => setData('external_registration_number', e.target.value)} placeholder="Government/Board Registration No." />
                    </Field>
                    <Field label="Years of experience" error={errors?.years_of_experience}>
                        <Input type="number" min="0" max="70" name="years_of_experience" value={data.years_of_experience ?? ''} onChange={e => setData('years_of_experience', e.target.value)} />
                    </Field>
                    <Field label="Employment type" error={errors?.employment_type}>
                        <Select name="employment_type" value={data.employment_type ?? ''} onChange={e => setData('employment_type', e.target.value)}>
                            <option value="">Select type</option>
                            <option value="full_time">Full time</option><option value="part_time">Part time</option>
                            <option value="contract">Contract</option><option value="volunteer">Volunteer</option>
                        </Select>
                    </Field>
                    <Field label="Emergency contact name" error={errors?.emergency_contact_name}>
                        <Input name="emergency_contact_name" value={data.emergency_contact_name ?? ''} onChange={e => setData('emergency_contact_name', e.target.value)} />
                    </Field>
                    <Field label="Emergency contact phone" error={errors?.emergency_contact_phone}>
                        <Input name="emergency_contact_phone" value={data.emergency_contact_phone ?? ''} onChange={e => setData('emergency_contact_phone', e.target.value)} />
                    </Field>
                    <Field label="Next of kin" error={errors?.next_of_kin}>
                        <Input name="next_of_kin" value={data.next_of_kin ?? ''} onChange={e => setData('next_of_kin', e.target.value)} />
                    </Field>
                    <Field label="National ID" error={errors?.national_id}>
                        <Input name="national_id" value={data.national_id ?? ''} onChange={e => setData('national_id', e.target.value)} />
                    </Field>
                </div>
            </section>

            {/* Status — edit only */}
            {isEdit && (
                <section className="card p-6">
                    <h3 className="font-semibold text-slate-800 mb-4 pb-2 border-b border-slate-100">Employment Status</h3>
                    <div className="w-48">
                        <Field label="Status" error={errors?.status} required>
                            <Select name="status" value={data.status} onChange={e => setData('status', e.target.value)}>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="on_leave">On Leave</option>
                                <option value="suspended">Suspended</option>
                                <option value="resigned">Resigned</option>
                                <option value="retired">Retired</option>
                            </Select>
                        </Field>
                    </div>
                </section>
            )}
        </div>
    )
}
