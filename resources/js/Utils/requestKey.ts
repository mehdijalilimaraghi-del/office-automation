/** Idempotency identifier only; never use as a credential. Works on local HTTP too. */
export function createRequestKey(): string {
    return (
        globalThis.crypto?.randomUUID?.() ??
        "xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx".replace(/[xy]/g, (c) => {
            const r = Math.floor(Math.random() * 16);
            return (c === "x" ? r : (r & 3) | 8).toString(16);
        })
    );
}
