<x-layouts::app title="CPPT">
    <livewire:rawat-jalan.cppt :visit-number="$visit" :section="$section" :check-queue-call="request()->boolean('check_queue_call')" />
</x-layouts::app>
