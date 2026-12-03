@php($rows = $getState() ?? [])
<div class="text-sm">
    <p class="mb-2 font-medium text-gray-950 dark:text-white">Perubahan data</p>
    @if (empty($rows))
        <p class="text-gray-500 dark:text-gray-400">Tidak ada data perubahan yang tercatat untuk aktivitas ini.</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead>
                    <tr class="border-b border-gray-200 dark:border-white/10">
                        <th class="py-2 pe-4 font-medium">Kolom</th>
                        <th class="py-2 pe-4 font-medium">Sebelum</th>
                        <th class="py-2 font-medium">Sesudah</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr class="border-b border-gray-100 align-top dark:border-white/5">
                            <td class="py-2 pe-4 font-mono text-xs">{{ $row['field'] }}</td>
                            <td class="py-2 pe-4 break-all text-gray-600 dark:text-gray-300">{{ $row['sebelum'] }}</td>
                            <td class="py-2 break-all">{{ $row['sesudah'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
