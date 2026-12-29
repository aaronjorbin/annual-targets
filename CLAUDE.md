# Annual Targets

## GitHub Actions

Every action used in `.github/workflows` must be pinned to a full 40-character commit SHA, never to a
tag or a branch, with the release it belongs to in a comment:

```yaml
uses: actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1 # v7.0.1
```

Find the SHA with `git ls-remote --tags https://github.com/<owner>/<repo>`. For an annotated tag, use
the line ending in `^{}`: that is the commit, and the other is only the tag.
