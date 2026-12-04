{{-- Cover photo: pick a file, see it immediately, and it is saved in place. --}}
<script>
(function () {
    const input = document.getElementById('cover-input');
    if (! input) return;

    const csrf = (document.querySelector('meta[name=csrf-token]') || {}).content
        || (document.querySelector('input[name=_token]') || {}).value || '';
    const url = @json(route('profile.cover'));
    const box = document.getElementById('cover') || document.getElementById('cover-preview');

    function paint(src) {
        if (! box) return;
        box.style.backgroundImage = 'url(' + src + ')';
        box.style.backgroundSize = 'cover';
        box.style.backgroundPosition = 'center';
    }

    input.addEventListener('change', async function () {
        const file = this.files && this.files[0];
        if (! file) return;

        paint(URL.createObjectURL(file));      // the picture shows before the upload ends

        const data = new FormData();
        data.append('cover', file);
        data.append('_token', csrf);

        try {
            const res = await fetch(url, {
                method: 'POST',
                body: data,
                headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
            });
            const body = await res.json().catch(() => ({}));

            if (res.ok && body.url) {
                paint(body.url);
                if (window.wasalToast) wasalToast(body.message);
            } else if (window.wasalToast) {
                wasalToast(body.errors ? Object.values(body.errors)[0][0] : (body.message || @json(__('مش قادر أرفع الغلاف.'))));
            }
        } catch (e) {
            if (window.wasalToast) wasalToast(@json(__('مش قادر أرفع الغلاف.')));
        } finally {
            this.value = '';
        }
    });
})();
</script>
