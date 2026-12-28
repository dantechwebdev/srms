import { Head, Link, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { useLearnerTerms } from '../../hooks/useLabels'
export default function AdmissionsCreate({ classes = [], sessions = [] }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const { data, setData, post, processing, errors } = useForm({ first_name:'', last_name:'', middle_name:'', date_of_birth:'', gender:'', intended_class_id:'', academic_session_id:'', guardian_name:'', guardian_phone:'', guardian_email:'', guardian_relationship:'', address:'', previous_school:'' })
    const submit = e => { e.preventDefault(); post('/admin/admissions') }
    const field = (name, label, type='text', required=false) => <label className="block text-sm font-medium text-slate-700">{label}{required ? ' *' : ''}<input required={required} type={type} value={data[name]} onChange={e=>setData(name,e.target.value)} className="form-input mt-1 w-full" />{errors[name] && <span className="text-xs text-red-600">{errors[name]}</span>}</label>
    return <>
        <Head title="New admission" /><AdminLayout title="New admission">
            <form onSubmit={submit} className="max-w-4xl space-y-5">
                <div className="page-header"><div><h2 className="page-title">New application</h2><p className="page-subtitle">An applicant becomes a {learnerTerm} only after approval.</p></div><Link href="/admin/admissions" className="btn-secondary">Back</Link></div>
                <section className="card p-6 space-y-4"><h3 className="font-semibold">Applicant details</h3><div className="grid gap-4 sm:grid-cols-2">
                    {field('first_name','First name','text',true)}{field('last_name','Last name','text',true)}{field('middle_name','Middle name')}{field('date_of_birth','Date of birth','date',true)}
                    <label className="block text-sm">Gender *<select required value={data.gender} onChange={e=>setData('gender',e.target.value)} className="form-select mt-1 w-full"><option value="">Select</option><option value="male">Male</option><option value="female">Female</option><option value="other">Other</option></select>{errors.gender && <span className="text-xs text-red-600">{errors.gender}</span>}</label>
                    <label className="block text-sm">Intended class *<select required value={data.intended_class_id} onChange={e=>setData('intended_class_id',e.target.value)} className="form-select mt-1 w-full"><option value="">Select class</option>{classes.map(c=><option key={c.id} value={c.id}>{c.name}</option>)}</select>{errors.intended_class_id && <span className="text-xs text-red-600">{errors.intended_class_id}</span>}</label>
                    <label className="block text-sm">Academic session<select value={data.academic_session_id} onChange={e=>setData('academic_session_id',e.target.value)} className="form-select mt-1 w-full"><option value="">Not specified</option>{sessions.map(s=><option key={s.id} value={s.id}>{s.name}</option>)}</select></label>
                </div></section>
                <section className="card p-6 space-y-4"><h3 className="font-semibold">Parent / guardian</h3><div className="grid gap-4 sm:grid-cols-2">{field('guardian_name','Guardian full name','text',true)}{field('guardian_phone','Phone number','tel',true)}{field('guardian_email','Email','email')}{field('guardian_relationship','Relationship')}<div className="sm:col-span-2">{field('address','Home address')}</div></div></section>
                <section className="card p-6">{field('previous_school','Previous school (if any)')}</section>
                <div className="flex justify-end"><button disabled={processing} className="btn-primary">{processing ? 'Saving…' : 'Submit application'}</button></div>
            </form>
        </AdminLayout>
    </>
}
