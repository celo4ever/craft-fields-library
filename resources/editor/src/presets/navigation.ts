/** Page navigation, behind an object so tests can replace it. */
export const navigation = {
  /**
   * @pre url is a CP URL.
   * @post The browser loads url.
   */
  assign(url: string): void {
    window.location.assign(url);
  },

  /**
   * @pre url is a path of the page's own origin (a filter kept in the query).
   * @post The page's URL is url, with no new history entry and nothing loaded.
   */
  replace(url: string): void {
    window.history.replaceState(window.history.state, '', url);
  },

  /**
   * @pre none.
   * @post The page loads again.
   */
  reload(): void {
    window.location.reload();
  },

  /**
   * @pre none.
   * @post Returns the page's URL.
   */
  href(): string {
    return window.location.href;
  },
};
