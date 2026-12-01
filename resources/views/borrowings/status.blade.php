<div class="operation-states">
    <x-state :value="$loan->displayStatus()" :labels="\App\Models\Borrowing::DISPLAY_STATUSES"/>
    @if($scheduleStatus = $loan->scheduleStatus())
        <x-state :value="$scheduleStatus" :labels="\App\Support\SchoolSchedule::STATUS_LABELS"/>
    @endif
</div>
