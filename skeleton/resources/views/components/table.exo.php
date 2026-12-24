{{--
    Data table. Required: $caption, $headings, $rows (rows of text), $empty.
    On narrow screens the table scrolls sideways.
--}}
@if($rows === [])
    <p class="empty">{{ $empty }}</p>
@else
    <div class="table" tabindex="0" role="region" aria-label="{{ $caption }}">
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
