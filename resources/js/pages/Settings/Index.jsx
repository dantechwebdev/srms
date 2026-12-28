import { Head, useForm, usePage } from '@inertiajs/react'
import ImageUpload from '../../components/ImageUpload'
import AdminLayout from '../../components/layout/AdminLayout'
import SharedSettingsNotice from '../../components/SharedSettingsNotice'

const GROUP_META = {
    identity:     { label: 'School Identity',      icon: '🏫' },
    contact:      { label: 'Contact Information',  icon: '📞' },
    academic:     { label: 'Academic Settings',    icon: '📅' },
    report_cards: { label: 'Report Card Settings', icon: '📄' },
    notifications:{ label: 'Email Notifications',  icon: '✉️' },
}

const ON_OFF = [{ value: '1', label: 'On' }, { value: '0', label: 'Off' }]
const SELECT_FIELDS = {
    notify_admissions: ON_OFF,
    notify_fee_reminders: ON_OFF,
    notify_report_cards: ON_OFF,
    current_term: [
        { value: 'term_1', label: 'Term 1' },
        { value: 'term_2', label: 'Term 2' },
        { value: 'term_3', label: 'Term 3' },
    ],
    school_type: [
        { value: 'Primary',   label: 'Primary School' },
        { value: 'Secondary', label: 'Secondary School' },
        { value: 'Mixed',     label: 'Mixed (Primary + Secondary)' },
    ],
    grading_scale: [
        { value: '8-4-4', label: '8-4-4 (Kenya)' },
        { value: 'CBC',   label: 'CBC (Competency Based)' },
        { value: 'IGCSE', label: 'IGCSE' },
    ],
}

export default function SettingsIndex({ settings, sharedSettings }) {
    const canManageShared = sharedSettings?.can_manage ?? true
    // Notification toggles belong to this module; everything else on
    // this page is shared installation identity/branding.
    const isEditable = (key) => canManageShared || key.startsWith('notify_')
    // Flatten all settings into a single key-value object for the form
    const IMAGE_KEYS = ['school_logo_path', 'website_hero_image']
    const { school } = usePage().props
    const initialValues = {}
    Object.values(settings).forEach(group => {
        if (Array.isArray(group)) {
            group.forEach(item => { if (!IMAGE_KEYS.includes(item.key)) initialValues[item.key] = item.value ?? '' })
        } else {
            Object.values(group).forEach(item => {
                if (item && item.key && !IMAGE_KEYS.includes(item.key)) initialValues[item.key] = item.value ?? ''
            })
        }
    })

    const { data, setData, put, processing, wasSuccessful, errors } = useForm({
        settings: initialValues,
    })

    const submit = e => {
        e.preventDefault()
        put('/admin/settings')
    }

    const setValue = (key, value) => {
        setData('settings', { ...data.settings, [key]: value })
    }

    // Re-group settings from the server response into a usable structure
    const groups = Object.entries(settings).map(([groupKey, items]) => {
        const itemList = Array.isArray(items)
            ? items
            : Object.values(items).filter(Boolean)

        return {
            key:   groupKey,
            meta:  GROUP_META[groupKey] ?? { label: groupKey, icon: '⚙️' },
            items: itemList,
        }
    }).filter(g => g.items.length > 0)

    return (
        <>
            <Head title="Settings" />
            <AdminLayout title="Settings">
                <form onSubmit={submit} className="max-w-2xl space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">System Settings</h2>
                            <p className="page-subtitle">
                                School configuration, academic year, and report card defaults.
                            </p>
                        </div>
                        <button type="submit" disabled={processing} className="btn-primary">
                            {processing ? 'Saving…' : 'Save Settings'}
                        </button>
                    </div>

                    <section className="card p-6">
                        <ImageUpload
                            disabled={!canManageShared}
                            label="School logo"
                            shape="rounded"
                            currentUrl={school?.logo_url ?? null}
                            uploadUrl="/admin/settings/logo"
                            removeUrl="/admin/settings/logo"
                            initials={(school?.name ?? 'S')[0]}
                        />
                        <p className="text-xs text-slate-400 mt-3">Shown on the public school website and in school branding.</p>
                    </section>

                    <SharedSettingsNotice sharedSettings={sharedSettings} />

                    {wasSuccessful && (
                        <div className="px-4 py-3 bg-green-50 border border-green-200 rounded-lg text-sm text-green-800">
                            ✓ Settings saved successfully.
                        </div>
                    )}

                    {groups.map(group => (
                        <section key={group.key} className="card p-6 space-y-4">
                            <h3 className="font-semibold text-slate-800 pb-2 border-b border-slate-100 flex items-center gap-2">
                                <span>{group.meta.icon}</span>
                                <span>{group.meta.label}</span>
                            </h3>

                            {group.items.map(item => {
                                if (!item || !item.key || IMAGE_KEYS.includes(item.key)) return null
                                const selectOpts = SELECT_FIELDS[item.key]
                                const value = data.settings[item.key] ?? ''

                                return (
                                    <div key={item.key}>
                                        <label className="label">
                                            {item.label ?? item.key}
                                        </label>

                                        {selectOpts ? (
                                            <select
                                                className="input"
                                                disabled={!isEditable(item.key)}
                                                value={value}
                                                onChange={e => setValue(item.key, e.target.value)}
                                            >
                                                {selectOpts.map(opt => (
                                                    <option key={opt.value} value={opt.value}>
                                                        {opt.label}
                                                    </option>
                                                ))}
                                            </select>
                                        ) : item.key.includes('footer') || item.key.includes('address') ? (
                                            <textarea
                                                className="input resize-none"
                                                disabled={!isEditable(item.key)}
                                                rows={2}
                                                value={value}
                                                onChange={e => setValue(item.key, e.target.value)}
                                            />
                                        ) : (
                                            <input
                                                type={item.key.includes('year') ? 'number' : 'text'}
                                                className="input"
                                                disabled={!isEditable(item.key)}
                                                value={value}
                                                onChange={e => setValue(item.key, e.target.value)}
                                                min={item.key.includes('year') ? 2000 : undefined}
                                                max={item.key.includes('year') ? 2100 : undefined}
                                            />
                                        )}
                                    </div>
                                )
                            })}
                        </section>
                    ))}

                    <div className="flex justify-end pb-6">
                        <button type="submit" disabled={processing} className="btn-primary">
                            {processing ? 'Saving…' : 'Save Settings'}
                        </button>
                    </div>
                </form>
            </AdminLayout>
        </>
    )
}
