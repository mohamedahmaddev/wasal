# Wasal's local Tailwind stylesheet

The templates use Tailwind 3 utilities. The pinned tooling here builds the static stylesheet committed at `public/css/wasal-tailwind.css`; production serves it directly and needs no Node or remote script. Keep it after `wasal.css` in the layouts to match the original cascade.

After adding or changing utility classes in a Blade template or public JavaScript, run from the repository root:

```sh
npm --prefix tools/wasal-tailwind ci
npm --prefix tools/wasal-tailwind run build
```

Commit the regenerated stylesheet with the templates. If a class is constructed dynamically, add its full values to `tailwind.config.cjs` so the build keeps them.
