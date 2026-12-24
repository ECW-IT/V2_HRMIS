<div class="space-y-3">
    @include('corehr::partials.action-feedback')

    @can('employee.bank.manage')
        <div class="rounded bg-white p-3 shadow">
            <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Bank <span class="text-red-500">*</span></label>
                    <select wire:model.live="bankId" class="w-full rounded border px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500 @error('bankId') border-red-400 @enderror">
                        <option value="">— Select —</option>
                        @foreach($banks as $bank)
                            <option value="{{ $bank->id }}">{{ $bank->name }}</option>
                        @endforeach
                    </select>
                    @error('bankId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Branch <span class="text-red-500">*</span></label>
                    <select wire:model.live="bankBranchId" class="w-full rounded border px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500 @error('bankBranchId') border-red-400 @enderror">
                        <option value="">— Select —</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                        @endforeach
                    </select>
                    @error('bankBranchId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Account no. <span class="text-red-500">*</span></label>
                    <input wire:model.blur="accountNo" type="text" maxlength="30"
                        class="w-full rounded border px-3 py-1.5 font-mono text-sm focus:outline-none focus:ring-1 focus:ring-blue-500 @error('accountNo') border-red-400 @enderror" />
                    @error('accountNo')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="mt-3 flex justify-end">
                <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save"
                    class="rounded bg-blue-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">Save</button>
            </div>
        </div>
    @else
        @if($current && ! $current->is_cash)
            <div class="rounded bg-white p-3 shadow">
                <div class="grid grid-cols-1 gap-3 text-sm md:grid-cols-3">
                    <div>
                        <p class="text-xs font-medium text-gray-600">Bank</p>
                        <p class="text-gray-800">{{ $current->bank?->name ?: '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-medium text-gray-600">Branch</p>
                        <p class="text-gray-800">{{ $current->branch?->name ?: '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-medium text-gray-600">Account no.</p>
                        <p class="font-mono text-gray-800">{{ $current->account_no ?: '—' }}</p>
                    </div>
                </div>
            </div>
        @elseif($current && $current->is_cash)
            <p class="rounded bg-white px-3 py-4 text-sm text-gray-700 shadow">Paid in cash</p>
        @else
            <p class="rounded bg-white px-3 py-4 text-center text-sm text-gray-500 shadow">No bank account recorded.</p>
        @endif
    @endcan
</div>
