import { onBeforeUnmount, onMounted } from 'vue';

/**
 * @pre none.
 * @post Returns the beforeunload listener that asks the browser to confirm leaving only while isDirty()
 *       is true (Q7).
 */
export function beforeUnloadListener(isDirty: () => boolean): (event: BeforeUnloadEvent) => void {
  return (event: BeforeUnloadEvent) => {
    if (!isDirty()) {
      return;
    }
    event.preventDefault();
    event.returnValue = '';
  };
}

/**
 * Composable: warns before leaving the page with unsaved changes.
 *
 * @pre called in a component's setup.
 * @post While the component is mounted, window's beforeunload runs beforeUnloadListener(isDirty); the
 *       listener is removed on unmount.
 */
export function useBeforeUnload(isDirty: () => boolean): void {
  const listener = beforeUnloadListener(isDirty) as EventListener;
  onMounted(() => window.addEventListener('beforeunload', listener));
  onBeforeUnmount(() => window.removeEventListener('beforeunload', listener));
}
