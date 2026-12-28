{{--
    Data table. Required: $caption, $headings, $rows (rows of text), $empty.
    Optional: $stack, true to show three columns as a list on phones.
    Otherwise the table scrolls sideways there.
--}}
@if($rows === [])
    <p class="empty">{{ $empty }}</p>
@else
    <div class="table{{ ($stack ?? false) ? ' table--stack' : '' }}" tabindex="0" role="region" aria-label="{{ $caption }}">
        <table>
            <thead>
                <tr>
                    @foreach($headings as $heading)
                        <th scope="col">{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($rows as $row)
                    <tr>
                        @foreach($row as $cell)
                            <td>{{ $cell }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
