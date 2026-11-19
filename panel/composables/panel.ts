import { getCurrentInstance } from "vue";
import type { Panel } from "kirby-types";
import "kirby-types/panel-globals";

/**
 * The Panel instance. It is created after the plugin scripts have been
 * loaded, so it is only read once a component renders, never at module
 * scope.
 */
export const usePanel = (): Panel => window.panel;

/**
 * The Panel's global helpers (`$helper`). Unlike the Panel services, they
 * are only reachable through a component instance, so this has to be
 * called during `setup()`.
 */
export const useHelper = () => {
  const helper = getCurrentInstance()?.proxy?.$helper;

  if (helper === undefined || helper === null) {
    throw new Error(
      "garzelice/social: $helper is only available during component setup"
    );
  }

  return helper;
};
