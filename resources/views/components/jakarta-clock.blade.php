@props(['time', 'running'])

<div
    x-data="{
        clockInterval: null,
        init() {
            const jakartaClock = new Intl.DateTimeFormat('en-GB', {
                timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23'
            });
            const tick = () => {
                if (this.$wire[@js($running)]) {
                    this.$wire.$set(@js($time), jakartaClock.format(new Date()), false);
                }
            };
            tick();
            this.clockInterval = window.setInterval(tick, 1000);
        },
        destroy() {
            window.clearInterval(this.clockInterval);
        }
    }"
    {{ $attributes }}
>
    {{ $slot }}
</div>
