import type { PanelComponentExtension } from "kirby-types";

interface SortChange {
  element: { id: string };
  newIndex: number;
}

interface SortEvent {
  added?: SortChange;
  moved?: SortChange;
}

/**
 * The parts of `k-pagelist-field` this extension uses. They are not part
 * of the public component API, so they are typed here.
 */
interface PostsListFieldInstance {
  isSortable: boolean;
  state: {
    pagination: {
      offset?: number;
    };
  };
  request: (callback: () => Promise<unknown>) => Promise<unknown>;
  $api: {
    post: (path: string, data?: unknown) => Promise<unknown>;
  };
}

/**
 * The posts table field; the PHP side drops the built-in web
 * status flag and moves the workflow chip first. Dropping a row
 * stores an invisible sort key between the new neighbours
 * instead of changing the page position, so the list can stay
 * filtered and still sort by date by default.
 */
export const postsListField: PanelComponentExtension = {
  extends: "k-pagelist-field",
  methods: {
    async onChange(
      this: PostsListFieldInstance,
      event: SortEvent
    ): Promise<void> {
      const change = event.added ?? event.moved;

      if (change === undefined || this.isSortable !== true) {
        return;
      }

      const index = change.newIndex + (this.state.pagination.offset ?? 0);

      await this.request(() =>
        this.$api.post("garzelice-social/sort", {
          page: change.element.id,
          index
        })
      );
    }
  }
};
