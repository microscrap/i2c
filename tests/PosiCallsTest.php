<?php

declare(strict_types=1);

use Microscrap\Bindings\I2C\DataObjects\I2CBus;
use Microscrap\Bindings\I2C\Enums\I2CMsgFlag;

it('refuses a device that does not take I2C_SLAVE', function () {
    expect(i2c_open('/dev/null', 0x3C))->toBeNull()
        ->and(i2c_open('/dev/no-such-i2c', 0x3C))->toBeNull();
});

it('reads and writes raw bytes through the bus fd', function () {
    [$read, $write] = fifoPair();
    $writer = new I2CBus($write, '/dev/i2c-1', 0x3C);
    $reader = new I2CBus($read, '/dev/i2c-1', 0x3C);

    expect(i2c_write($writer, "\x00\xAE"))->toBe(2)
        ->and(i2c_read($reader, 8))->toBe("\x00\xAE");
});

it('returns an empty string for a combined transaction with no messages', function () {
    expect(i2c_rdwr(new I2CBus(-1, '/dev/i2c-1', 0x3C), []))->toBe('');
});

it('reports a combined transaction the fd refuses as false with errno', function () {
    $fd = track(posix_open('/dev/null', O_RDWR));
    $bus = new I2CBus($fd, '/dev/null', 0x3C);

    expect(i2c_rdwr($bus, [
        ['flags' => 0, 'data' => "\x0F"],
        ['flags' => I2CMsgFlag::M_RD->value, 'len' => 1],
    ]))->toBeFalse()
        ->and(posi_errno())->toBe(PHP_OS_FAMILY === 'Darwin' ? ENODEV : ENOTTY);
});

it('closes the bus fd', function () {
    [$read] = fifoPair();

    expect(i2c_close(new I2CBus($read, '/dev/i2c-1', 0x3C)))->toBe(0)
        ->and(fcntl($read, F_GETFD, null, $flags))->toBe(-1);
});

it('answers 0 and sends nothing when there is nothing to write from memory', function () {
    expect(i2c_write_from(new I2CBus(-1, '/dev/i2c-1', 0x3C), '', []))->toBe(0)
        ->and(i2c_write_from(new I2CBus(-1, '/dev/i2c-1', 0x3C), '', [[0, 0]]))->toBe(0);
});

it('refuses spans that are not pairs of ints with a length of at least 0 and an address, as -1', function () {
    $bus = new I2CBus(-1, '/dev/i2c-1', 0x3C);
    $span = posi_mem_alloc(4);

    expect(i2c_write_from($bus, "\x40", [[$span]]))->toBe(-1)
        ->and(i2c_write_from($bus, "\x40", [[$span, 4, 1]]))->toBe(-1)
        ->and(i2c_write_from($bus, "\x40", [[$span, '4']]))->toBe(-1)
        ->and(i2c_write_from($bus, "\x40", [[$span, -1]]))->toBe(-1)
        ->and(i2c_write_from($bus, "\x40", [[0, 4]]))->toBe(-1)
        ->and(i2c_write_from($bus, "\x40", [$span]))->toBe(-1);

    posi_mem_free($span);
});

it('refuses a message longer than the 65535 bytes i2c_msg can say, as -1, before reading any span', function () {
    $span = posi_mem_alloc(4);

    expect(i2c_write_from(new I2CBus(-1, '/dev/i2c-1', 0x3C), "\x40", [[$span, 65535]]))->toBe(-1)
        ->and(i2c_write_from(new I2CBus(-1, '/dev/i2c-1', 0x3C), str_repeat("\x40", 65532), [[$span, 4]]))->toBe(-1);

    posi_mem_free($span);
});

it('refuses a lead alone longer than 65535 bytes, as -1, and lets a lead of exactly 65535 past that check', function () {
    $fd = track(posix_open('/dev/null', O_RDWR));
    $refusing = new I2CBus($fd, '/dev/null', 0x3C);
    $closed = new I2CBus(-1, '/dev/i2c-1', 0x3C);
    $not_a_bus = PHP_OS_FAMILY === 'Darwin' ? ENODEV : ENOTTY;

    expect(i2c_write_from($refusing, "\x40", []))->toBe(-1)
        ->and(posi_errno())->toBe($not_a_bus)
        ->and(i2c_write_from($closed, str_repeat("\x40", 65536), []))->toBe(-1)
        ->and(posi_errno())->toBe($not_a_bus)
        ->and(i2c_write_from($closed, str_repeat("\x40", 65535), []))->toBe(-1)
        ->and(posi_errno())->toBe(EBADF);
});

it('reports a write from memory the fd refuses as -1 with errno', function () {
    $fd = track(posix_open('/dev/null', O_RDWR));
    $bus = new I2CBus($fd, '/dev/null', 0x3C);
    $span = posi_mem_alloc(4);
    posi_mem_write($span, "\x01\x02\x03\x04");

    expect(i2c_write_from($bus, "\x40", [[$span, 2], [$span + 2, 2]]))->toBe(-1)
        ->and(posi_errno())->toBe(PHP_OS_FAMILY === 'Darwin' ? ENODEV : ENOTTY);

    posi_mem_free($span);
});
