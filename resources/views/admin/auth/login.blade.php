<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin login</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
</head>
<body class="login-page">
<form class="login-box" method="post" action="{{ route('admin.login.attempt') }}">
    @csrf
    <h1><span>▶</span> Admin</h1>
    @if($errors->any())<div class="alert alert-error">{{ $errors->first() }}</div>@endif
    <label>Email <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"></label>
    <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
    <label class="check"><input type="checkbox" name="remember" value="1"> Remember me</label>
    <button class="btn btn-primary btn-block" type="submit">Log in</button>
</form>
</body>
</html>
