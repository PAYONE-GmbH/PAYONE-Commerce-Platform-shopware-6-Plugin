import Plugin from 'src/plugin-system/plugin.class';

export default class PcpStatusPlugin extends Plugin {
    init() {
        this.attempt = 0;
        this.stopped = false;

        window.addEventListener('pagehide', () => {
            this.stopped = true;
        });

        this.poll();
    }

    async poll() {
        if (this.stopped || this.attempt++ >= 12) {
            return;
        }

        try {
            const response = await fetch(this.el.dataset.pcpStatusUrl, {
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                cache: 'no-store'
            });

            if (!response.ok) {
                return;
            }

            const result = await response.json();

            if (['paid', 'authorized'].includes(result.state)) {
                this.el.textContent = this.el.dataset.pcpConfirmed;
                this.el.className = 'alert alert-success';
                return;
            }

            if (['failed', 'cancelled', 'rejected'].includes(result.state)) {
                this.el.textContent = this.el.dataset.pcpFailed;
                this.el.className = 'alert alert-danger';
                return;
            }
        } catch {
            // Keep the pending message; the server continues reconciliation.
        }

        window.setTimeout(
            () => this.poll(),
            Math.min(10000, 2000 + this.attempt * 750),
        );
    }
}