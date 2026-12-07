import axios from 'axios';
import { useNotificationsStore } from '@/utils/notification';

export type FieldErrors = Record<string, string>;

/**
 * Runs an API request. Validation errors (422) are returned per field so forms can show them next to the
 * inputs; other errors are shown as notification. Returns null if the request failed.
 */
export async function submitForm<T>(
    request: () => Promise<T>,
    errors: { value: FieldErrors },
    successMessage?: string
): Promise<T | null> {
    const { addNotification } = useNotificationsStore();
    errors.value = {};
    try {
        const result = await request();
        if (successMessage) {
            addNotification('success', successMessage);
        }
        return result;
    } catch (error) {
        if (axios.isAxiosError(error) && error.response?.status === 422) {
            const fieldErrors: Record<string, string[]> = error.response.data?.errors ?? {};
            errors.value = Object.fromEntries(
                Object.entries(fieldErrors).map(([field, messages]) => [field, messages[0] ?? ''])
            );
            addNotification(
                'error',
                'Please check the highlighted fields',
                error.response.data?.message
            );
        } else if (axios.isAxiosError(error)) {
            addNotification(
                'error',
                'The action failed',
                error.response?.data?.message ?? 'Please try again later.'
            );
        } else {
            addNotification('error', 'The action failed', 'Please try again later.');
        }
        return null;
    }
}
