import type { InjectionKey } from 'vue';
import { inject, provide } from 'vue';

/**
 * Where the profile forms send what they save. Somebody keeping their own
 * record posts to /profile; a super admin keeping a member of staff's posts to
 * /admin/staff/{id}/profile. The page decides, and every form, modal and the
 * photo picker beneath it follows, so the same components serve both.
 */
const key: InjectionKey<string> = Symbol('profileBase');

export function provideProfileBase(base: string): void {
    provide(key, base);
}

export function useProfileBase(): string {
    return inject(key, '/profile');
}
