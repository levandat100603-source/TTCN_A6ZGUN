<?php

// Integration checks against an isolated database created only for this run.
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $error) {
    fwrite(STDERR, 'FAILED: ' . $error->getMessage() . PHP_EOL);
    exit(1);
});
use Illuminate\Support\Facades\{DB, Artisan, Auth, Http, Mail, Hash};
use Illuminate\Http\Request;

$cfg = config('database.connections.mysql');
$cfg['database'] = null;
$cfg['url'] = null;
config(['database.connections.audit_server' => $cfg, 'cache.default' => 'array', 'mail.default' => 'array']);
$server = DB::connection('audit_server')->getPdo();
$name = 'ttcn_function_check_' . bin2hex(random_bytes(5));
$server->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$cfg['database'] = $name;
config(['database.connections.audit' => $cfg, 'database.default' => 'audit']);
$checks = 0;
$mailer = new class {
    public string $text = '';
    public function raw($text, $callback) { $this->text = $text; }
};
Mail::swap($mailer);
Http::fake(['*' => Http::response([['lat' => '10.8', 'lon' => '106.7']], 200)]);
Illuminate\Support\Facades\RateLimiter::for('api', fn () => Illuminate\Cache\RateLimiting\Limit::perMinute(10000));
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
function callApi($method, $path, $body = [], $token = null, $expected = 200, $files = []) {
    global $kernel, $checks;
    Auth::forgetGuards();
    $headers = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '127.0.0.1'];
    if ($token) $headers['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
    $request = Request::create('/api' . $path, $method, [], [], $files, $headers, json_encode($body));
    $response = $kernel->handle($request);
    $data = json_decode($response->getContent(), true);
    if ($response->getStatusCode() !== $expected) {
        throw new RuntimeException("$method $path: expected $expected, got " . $response->getStatusCode() . ' ' . substr($response->getContent(), 0, 700));
    }
    $checks++;
    echo "OK $method $path ($expected)\n";
    return $data;
}
function check($condition, $label) {
    global $checks;
    if (!$condition) throw new RuntimeException($label);
    $checks++;
    echo "OK $label\n";
}
try {
    check(Artisan::call('migrate', ['--database' => 'audit', '--force' => true]) === 0, 'Fresh migrations');
    check(Artisan::call('db:seed', ['--database' => 'audit', '--force' => true]) === 0, 'Seed accounts');
    callApi('GET', '/health');
    callApi('GET', '/rooms');
    callApi('GET', '/users', [], null, 401);
    callApi('GET', '/bookings', [], null, 401);
    callApi('POST', '/login', ['email' => 'user@bigsix.com', 'password' => 'wrong'], null, 422);
    $admin = callApi('POST', '/login', ['email' => 'admin@bigsix.com', 'password' => 'password'])['token'];
    $owner = callApi('POST', '/login', ['email' => 'saler@bigsix.com', 'password' => 'password'])['token'];
    $user = callApi('POST', '/login', ['email' => 'user@bigsix.com', 'password' => 'password'])['token'];
    callApi('GET', '/me', [], $user);
    callApi('GET', '/users', [], $user, 403);
    callApi('GET', '/users', [], $admin);
    callApi('DELETE', '/users/1', [], $admin, 403);
    check(App\Models\User::find(1)?->role === 'admin', 'Admin account cannot be deleted');
    $secondAdmin = App\Models\User::create(['name' => 'Second admin', 'email' => 'second-admin@example.test', 'password' => Hash::make('password'), 'role' => 'admin']);
    callApi('DELETE', '/users/' . $secondAdmin->id, [], $admin, 403);
    check($secondAdmin->fresh() !== null, 'Another admin also cannot be deleted');
    callApi('GET', '/users/1', [], $user, 403);
    callApi('GET', '/users/3', [], $user);
    callApi('PUT', '/users/1', ['name' => 'Other'], $user, 403);
    $passwordBefore = App\Models\User::find(3)->password;
    callApi('PUT', '/users/3', ['name' => 'Updated', 'password' => '', 'role' => 'admin'], $user);
    check(App\Models\User::find(3)->role === 'user' && App\Models\User::find(3)->password === $passwordBefore, 'Profile cannot escalate role or erase password');
    callApi('PUT', '/users/3', ['name' => str_repeat('a', 192)], $user, 422);
    $registration = ['name' => 'New user', 'email' => 'new@example.test', 'password' => 'password123', 'password_confirmation' => 'password123'];
    callApi('POST', '/register', $registration + ['role' => 'saler'], null, 422);
    callApi('POST', '/register', $registration, null, 202);
    preg_match('/\b(\d{6})\b/', $mailer->text, $match);
    check(isset($match[1]), 'OTP delivered to test mailer');
    callApi('POST', '/register/verify', ['email' => $registration['email'], 'code' => '000000'], null, 422);
    callApi('POST', '/register/resend-code', ['email' => $registration['email']]);
    preg_match('/\b(\d{6})\b/', $mailer->text, $match);
    $new = callApi('POST', '/register/verify', ['email' => $registration['email'], 'code' => $match[1]], null, 201);
    $other = $new['token'];
    check($new['user']['role'] === 'user' && $new['user']['email_verified_at'] !== null, 'Verified registration role and date');
    callApi('POST', '/register', $registration, null, 422);
    $room = ['title' => 'Test room', 'description' => 'Test', 'address' => 'Test', 'city' => 'Test', 'district' => 'Test', 'price' => 3500000, 'area' => 25, 'capacity' => 2, 'latitude' => 10.8, 'longitude' => 106.7, 'utilities' => ['wifi']];
    callApi('POST', '/rooms', $room, $user, 403);
    $r = callApi('POST', '/rooms', $room, $owner, 201);
    $id = $r['id'];
    callApi('GET', "/rooms/$id");
    callApi('GET', '/my-rooms', [], $owner);
    callApi('PUT', "/rooms/$id", ['title' => 'Hacked'], $user, 403);
    callApi('PUT', "/rooms/$id", ['owner_id' => 3, 'latitude' => 11, 'longitude' => 107], $owner);
    check(App\Models\Room::find($id)->owner_id === 2 && (float) App\Models\Room::find($id)->latitude === 11.0, 'Owner protected; coordinates update');
    $geocode = $room; unset($geocode['latitude'], $geocode['longitude']);
    $geo = callApi('POST', '/rooms', $geocode, $owner, 201);
    check((float) $geo['latitude'] === 10.8, 'Geocoding HTTP facade works with fake provider');
    callApi('POST', '/rooms', array_merge($room, ['capacity' => 0]), $owner, 422);
    callApi('POST', '/rooms', array_merge($room, ['title' => str_repeat('a', 192)]), $owner, 422);
    // Use an in-memory HTTP stub; no real Cloudinary upload or local image write.
    config(['cloudinary.cloud_name' => 'test', 'cloudinary.api_key' => 'test', 'cloudinary.api_secret' => 'test']);
    Http::swap(new Illuminate\Http\Client\Factory());
    Http::fake(['*' => Http::response(['secure_url' => 'https://example.test/room.png'], 200)]);
    $upload = Illuminate\Http\UploadedFile::fake()->image('room.png');
    $withImage = callApi('POST', '/rooms', $room, $owner, 201, ['image_files' => [$upload]]);
    check($withImage['images'] === ['https://example.test/room.png'], 'Image upload response persisted');
    callApi('PUT', '/rooms/' . $withImage['id'], ['images' => '', 'utilities' => ''], $owner);
    check(App\Models\Room::find($withImage['id'])->images === [], 'Removing every image persists an empty list');
    Http::swap(new Illuminate\Http\Client\Factory());
    Http::fake(['*' => Http::response([], 500)]);
    callApi('POST', '/rooms', $room, $owner, 422, ['image_files' => [$upload]]);
    callApi('POST', '/rooms', $room, $owner, 422, ['image_files' => [Illuminate\Http\UploadedFile::fake()->create('bad.txt', 10, 'text/plain')]]);
    callApi('POST', '/rooms', $room, $owner, 422, ['image_files' => [Illuminate\Http\UploadedFile::fake()->image('large.png')->size(2049)]]);
    $b = ['room_id' => $id, 'start_date' => date('Y-m-d'), 'rental_months' => 1];
    callApi('POST', '/bookings', array_merge($b, ['start_date' => '2000-01-01']), $user, 422);
    $b1 = callApi('POST', '/bookings', $b, $user, 201);
    $b2 = callApi('POST', '/bookings', $b, $other, 201);
    callApi('GET', '/bookings', [], $user);
    callApi('GET', '/bookings/' . $b1['id'], [], $other, 403);
    callApi('PUT', '/bookings/' . $b1['id'], ['status' => 'approved'], $user, 403);
    callApi('PUT', '/bookings/' . $b1['id'], ['status' => 'approved'], $owner);
    callApi('PUT', '/bookings/' . $b2['id'], ['status' => 'approved'], $owner, 409);
    callApi('PUT', '/bookings/' . $b2['id'], ['status' => 'rejected'], $owner);
    check(App\Models\Room::find($id)->status === 'rented', 'Rejecting another booking cannot reopen rented room');
    callApi('DELETE', '/bookings/' . $b1['id'], [], $user, 422);
    callApi('POST', '/bookings', $b, $user, 400);
    callApi('PUT', '/bookings/' . $b1['id'], ['status' => 'completed'], $owner);
    check(App\Models\Room::find($id)->status === 'available', 'Completing booking releases room');
    callApi('PUT', '/bookings/' . $b1['id'], ['status' => 'approved'], $owner, 422);
    $cancel = callApi('POST', '/bookings', $b, $user, 201);
    callApi('DELETE', '/bookings/' . $cancel['id'], [], $other, 403);
    callApi('DELETE', '/bookings/' . $cancel['id'], [], $user);
    callApi('POST', '/owner-registration-requests', ['id_number' => 'TEST'], $owner, 403);
    $req = callApi('POST', '/owner-registration-requests', ['id_number' => 'TEST', 'request_type' => 'landlord'], $user, 201)['request'];
    callApi('POST', '/owner-registration-requests', ['id_number' => 'TEST'], $user, 422);
    callApi('GET', '/owner-registration-requests', [], $user, 403);
    callApi('GET', '/owner-registration-requests', [], $admin);
    callApi('GET', '/owner-registration-requests/my-latest', [], $user);
    callApi('PUT', '/owner-registration-requests/' . $req['id'] . '/review', ['status' => 'approved'], $admin);
    check(App\Models\User::find(3)->role === 'saler', 'Owner approval grants role');
    callApi('PUT', '/owner-registration-requests/' . $req['id'] . '/review', ['status' => 'rejected'], $admin, 422);
    callApi('POST', '/owner-registration-requests/' . $req['id'] . '/seen-approved-notice', [], $user);
    $rejected = callApi('POST', '/owner-registration-requests', ['id_number' => 'TEST-2'], $other, 201)['request'];
    callApi('PUT', '/owner-registration-requests/' . $rejected['id'] . '/review', ['status' => 'rejected', 'admin_note' => 'Test note'], $admin);
    callApi('POST', '/owner-registration-requests/' . $rejected['id'] . '/seen-rejected-notice', [], $other);
    callApi('POST', '/owner-registration-requests/' . $rejected['id'] . '/seen-rejected-notice', [], $user, 404);
    $newPassword = 'new-password-123';
    callApi('PUT', '/users/' . $new['user']['id'], ['password' => $newPassword, 'password_confirmation' => $newPassword], $other);
    callApi('POST', '/login', ['email' => $registration['email'], 'password' => 'password123'], null, 422);
    callApi('POST', '/login', ['email' => $registration['email'], 'password' => $newPassword]);
    $expired = array_merge($registration, ['email' => 'expired@example.test']);
    callApi('POST', '/register', $expired, null, 202);
    App\Models\PendingRegistration::where('email', $expired['email'])->update(['verification_expires_at' => now()->subMinute()]);
    preg_match('/\b(\d{6})\b/', $mailer->text, $match);
    callApi('POST', '/register/verify', ['email' => $expired['email'], 'code' => $match[1]], null, 422);
    check(!App\Models\User::where('email', $expired['email'])->exists(), 'Expired OTP never creates account');
    callApi('GET', '/bookings?per_page=1&page=2', [], $admin);
    callApi('GET', '/rooms?per_page=1&page=2');
    callApi('DELETE', '/users/' . $new['user']['id'], [], $user, 403);
    callApi('DELETE', '/rooms/' . $geo['id'], [], $other, 403);
    callApi('DELETE', '/rooms/' . $geo['id'], [], $owner);
    callApi('POST', '/logout', [], $other);
    callApi('GET', '/me', [], $other, 401);
    callApi('DELETE', '/users/' . $new['user']['id'], [], $admin);
    echo "PASSED: $checks integration checks. External email/maps mocked; application data unchanged.\n";
} finally {
    $server->exec("DROP DATABASE `$name`");
}
