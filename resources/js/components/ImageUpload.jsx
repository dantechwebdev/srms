import { router } from '@inertiajs/react'
import { useRef, useState } from 'react'

/**
 * Passport/logo picker: preview, upload/replace, remove.
 *
 * Posts multipart `photo` to `uploadUrl` and DELETEs `removeUrl`
 * (ProfileImageController). Uses router directly — not a <form> — so it
 * can sit inside another page's form without nesting forms; buttons are
 * type="button" for the same reason. Validation errors come back in the
 * Inertia `errors` prop under `photo`.
 *
 * Props: currentUrl (string|null), uploadUrl, removeUrl, label,
 *        initials (placeholder text when no image), shape ('circle'|'rounded')
 */
export default function ImageUpload({ currentUrl, uploadUrl, removeUrl, label = 'Photo', initials = '?', shape = 'circle', disabled = false }) {
    const inputRef = useRef(null)
    const [preview, setPreview] = useState(null)
    const [processing, setProcessing] = useState(false)
    const [error, setError] = useState(null)

    const shown = preview ?? currentUrl
    const rounded = shape === 'circle' ? 'rounded-full' : 'rounded-lg'

    const pick = (e) => {
        const file = e.target.files?.[0]
        e.target.value = ''
        if (!file) return
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            setError('The image must be a JPG, PNG or WebP file.')
            return
        }
        if (file.size > 2 * 1024 * 1024) {
            setError('The image must not be larger than 2 MB.')
            return
        }
        setError(null)
        setPreview(URL.createObjectURL(file))
        setProcessing(true)
        router.post(uploadUrl, { photo: file }, {
            forceFormData: true,
            preserveScroll: true,
            onError: (errors) => { setError(errors.photo ?? 'Upload failed.'); setPreview(null) },
            onFinish: () => setProcessing(false),
        })
    }

    const remove = () => {
        if (!confirm(`Remove this ${label.toLowerCase()}?`)) return
        setError(null)
        setProcessing(true)
        router.delete(removeUrl, {
            preserveScroll: true,
            onSuccess: () => setPreview(null),
            onError: () => setError('Could not remove the image.'),
            onFinish: () => setProcessing(false),
        })
    }

    return (
        <div className="flex items-center gap-4">
            {shown ? (
                <img src={shown} alt={label} className={`w-20 h-20 ${rounded} object-cover border border-slate-200 shrink-0`} />
            ) : (
                <div className={`w-20 h-20 ${rounded} bg-slate-100 flex items-center justify-center shrink-0`} aria-label={`No ${label.toLowerCase()}`}>
                    <span className="text-slate-500 font-semibold text-2xl">{initials}</span>
                </div>
            )}
            <div className="space-y-2">
                <p className="text-sm font-medium text-slate-700">{label}</p>
                <div className="flex gap-2">
                    <button type="button" disabled={processing || disabled} onClick={() => inputRef.current?.click()} className="btn-secondary text-sm">
                        {processing ? 'Uploading…' : currentUrl ? 'Replace' : 'Upload'}
                    </button>
                    {currentUrl && (
                        <button type="button" disabled={processing || disabled} onClick={remove} className="btn-ghost text-sm text-red-600">
                            Remove
                        </button>
                    )}
                </div>
                <p className="text-xs text-slate-400">JPG, PNG or WebP, up to 2 MB.</p>
                {error && <p className="text-xs text-red-600">{error}</p>}
                <input ref={inputRef} type="file" accept="image/jpeg,image/png,image/webp" className="hidden" onChange={pick} />
            </div>
        </div>
    )
}

/** Small avatar for lists/rosters: photo when present, initials otherwise. */
export function Avatar({ photoUrl, firstName = '', lastName = '', className = 'w-9 h-9 text-xs' }) {
    if (photoUrl) {
        return <img src={photoUrl} alt="" className={`${className} rounded-full object-cover shrink-0`} />
    }
    return (
        <span className={`${className} rounded-full bg-slate-100 text-slate-600 font-semibold flex items-center justify-center shrink-0`} aria-hidden="true">
            {`${firstName[0] ?? ''}${lastName[0] ?? ''}`.toUpperCase() || '?'}
        </span>
    )
}
