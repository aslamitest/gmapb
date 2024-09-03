<form method="POST" action="https://test1.ac9.ir/user/{{$user->id}}">
    @csrf
    @method('PUT')

    <label for="id">ID:</label>
    <input type="text" id="id" value="{{ $user->id }}" readonly>

    <label for="group_number">Group Number:</label>
    <input type="number" name="group_number" id="group_number" value="{{ $user->group_number }}">

    <label for="unique_code">Unique Code:</label>
    <input type="text" name="unique_code" id="unique_code" value="{{ $user->unique_code }}">

    <label for="name">Name:</label>
    <input type="text" name="name" id="name" value="{{ $user->name }}">

    <label for="location">Location:</label>
    <input type="text" name="location" id="location" value="{{ $user->location }}">

    <button type="submit">Save</button>
</form>

<h3>Other Users with the Same Code:</h3>
<ul>
    @foreach($similarUsers as $similarUser)
        <li>ID: {{ $similarUser->id }} - Group: {{ $similarUser->group_number }} - Location: {{ $similarUser->location }}</li>
    @endforeach
</ul>

