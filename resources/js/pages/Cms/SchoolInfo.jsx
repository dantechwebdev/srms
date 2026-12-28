import { Head, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import SharedSettingsNotice from '../../components/SharedSettingsNotice'

const GROUP_LABELS = {
    identity: 'School Identity',
    contact:  'Contact Information',
    academic: 'Academic Settings',
}

export default function SchoolInfo({ info, sharedSettings }) {
    const canManageShared = sharedSettings?.can_manage ?? true
    const allSettings = {}
    Object.values(info).flat().forEach(item => { allSettings[item.key] = item.value ?? '' })

    const { data, setData, put, processing, wasSuccessful } = useForm({ settings: allSettings })

    const submit = e => { e.preventDefault(); put('/admin/cms/school-info') }

    return (
        <>
            <Head title="School Information" />
            <AdminLayout title="School Information">
                <form onSubmit={submit} className="max-w-2xl space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">School Information</h2>
                            <p className="page-subtitle">These details appear on report cards and official documents.</p>
                        </div>
                        {canManageShared && (
                            <button type="submit" disabled={processing} className="btn-primary">
                                {processing ? 'Saving…' : 'Save Changes'}
                            </button>
                        )}
                    </div>

                    <SharedSettingsNotice sharedSettings={sharedSettings} />

                    {wasSuccessful && (
                        <div className="px-4 py-3 bg-green-50 border border-green-200 rounded-lg text-sm text-green-800">
                            School information updated successfully.
                        </div>
                    )}

                    {Object.entries(info).map(([group, items]) => (
                        <section key={group} className="card p-6 space-y-4">
                            <h3 className="font-semibold text-slate-800 pb-2 border-b border-slate-100">
                                {GROUP_LABELS[group] ?? group}
                            </h3>
                            {items.map(item => (
                                <div key={item.key}>
                                    <label className="label">{item.label ?? item.key}</label>
                                    <input
                                        type="text"
                                        className="input"
                                        disabled={!canManageShared}
                                        value={data.settings[item.key] ?? ''}
                                        onChange={e => setData('settings', { ...data.settings, [item.key]: e.target.value })}
                                    />
                                </div>
                            ))}
                        </section>
                    ))}

                    <div className="flex justify-end pb-6">
                        {canManageShared && (
                            <button type="submit" disabled={processing} className="btn-primary">
                                {processing ? 'Saving…' : 'Save Changes'}
                            </button>
                        )}
                    </div>
                </form>
            </AdminLayout>
        </>
    )
}
