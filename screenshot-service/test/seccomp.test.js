import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const profile = JSON.parse(readFileSync(new URL('../seccomp.json', import.meta.url), 'utf8'));
const allowed = new Set(profile.syscalls.filter((s) => s.action === 'SCMP_ACT_ALLOW').flatMap((s) => s.names));

test('the profile is an allow-list: default action denies', () => {
  assert.equal(profile.defaultAction, 'SCMP_ACT_ERRNO');
});

test('dangerous syscalls are not allowed', () => {
  const forbidden = [
    'io_uring_setup', 'io_uring_enter', 'io_uring_register', 'fsopen', 'fsconfig', 'fsmount', 'fspick', 'open_tree', 'move_mount', 'mount_setattr',
    'mount', 'umount2', 'umount', 'pivot_root', 'ptrace', 'process_vm_readv', 'process_vm_writev', 'bpf', 'perf_event_open', 'keyctl', 'add_key',
    'request_key', 'userfaultfd', 'kexec_load', 'kexec_file_load', 'init_module', 'finit_module', 'delete_module', 'reboot', 'swapon', 'swapoff',
    'settimeofday', 'clock_settime', 'name_to_handle_at', 'open_by_handle_at', 'mbind', 'set_mempolicy', 'move_pages', 'iopl', 'ioperm', 'sethostname',
    'setdomainname', 'acct', 'quotactl', 'lookup_dcookie', 'kcmp', 'pidfd_getfd', 'landlock_create_ruleset', 'unshare_none',
  ];
  for (const name of forbidden) assert.equal(allowed.has(name), false, `${name} must not be allowed`);
});

test('only what the Chromium namespace sandbox needs is added on top of the default set', () => {
  for (const name of ['clone', 'unshare', 'setns', 'chroot']) assert.equal(allowed.has(name), true, name);
  const unconditional = profile.syscalls.find((s) => s.names.includes('clone3'));
  assert.equal(unconditional.action, 'SCMP_ACT_ERRNO');
  assert.equal(unconditional.errnoRet, 38); // ENOSYS: glibc falls back to clone
});

test('basic runtime syscalls remain available', () => {
  for (const name of ['read', 'write', 'mmap', 'futex', 'epoll_wait', 'socket', 'connect', 'execve', 'openat', 'prctl', 'seccomp']) assert.equal(allowed.has(name), true, name);
});
