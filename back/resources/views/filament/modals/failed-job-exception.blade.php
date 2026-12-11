<div class="space-y-4">
    <div class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
        <div>
            <span class="font-semibold text-gray-700 dark:text-gray-300">ჯობი:</span>
            <span class="text-gray-900 dark:text-white">{{ $record->jobDisplayName() }}</span>
        </div>
        <div>
            <span class="font-semibold text-gray-700 dark:text-gray-300">დრო:</span>
            <span class="text-gray-900 dark:text-white">{{ $record->failed_at?->timezone('Asia/Tbilisi')->format('d.m.Y H:i:s') ?? '—' }}</span>
        </div>
        <div>
            <span class="font-semibold text-gray-700 dark:text-gray-300">რიგი / კავშირი:</span>
            <span class="text-gray-900 dark:text-white">{{ $record->queue }} / {{ $record->connection }}</span>
        </div>
        <div>
            <span class="font-semibold text-gray-700 dark:text-gray-300">UUID:</span>
            <span class="font-mono text-xs text-gray-900 dark:text-white">{{ $record->uuid }}</span>
        </div>
    </div>

    <div>
        <div class="mb-1 text-sm font-semibold text-gray-700 dark:text-gray-300">შეცდომის სრული ტექსტი (Stack Trace)</div>
        <pre class="max-h-96 overflow-auto whitespace-pre-wrap break-words rounded-lg bg-gray-950 p-4 font-mono text-xs text-gray-100">{{ $record->exception }}</pre>
    </div>
</div>
