import { defineConfig } from 'vitepress'

// https://vitepress.dev/reference/site-config
export default defineConfig({
  title: "Graphita",
  description: "High-performance PHP Graph Theory and Pathfinding Engine.",

  base: '/graphita/',

  // Show "Last updated" on each page (the deploy workflow checks out full history).
  lastUpdated: true,

  themeConfig: {
    // Right-hand "On this page" outline: include ## and ### headings
    outline: [2, 3],

    // Top Navigation Bar
    nav: [
      { text: 'Home', link: '/' },
      { text: 'Documentation', link: '/guide/getting-started' },
      {
        text: 'v2.2.0',
        items: [
          { text: 'Release Notes', link: '/guide/release-notes' },
          { text: 'Upgrade Guide', link: '/guide/upgrading' },
          { text: 'Contribution Guide', link: '/guide/contributing' },
          { text: 'All Releases', link: 'https://github.com/graphita/graphita/releases' }
        ]
      }
    ],

    // Left Sidebar Configuration
    sidebar: [
      {
        text: 'Prologue',
        collapsed: false,
        items: [
          { text: 'Release Notes', link: '/guide/release-notes' },
          { text: 'Upgrade Guide', link: '/guide/upgrading' },
          { text: 'Contribution Guide', link: '/guide/contributing' },
        ]
      },
      {
        text: 'Getting Started',
        collapsed: false,
        items: [
          { text: 'Installation', link: '/guide/installation' },
          { text: 'Quick Start', link: '/guide/getting-started' },
          { text: 'Core Concepts', link: '/guide/core-concepts' },
        ]
      },
      {
        text: 'The Basics',
        collapsed: false,
        items: [
          { text: 'Graphs', link: '/core/graph' },
          { text: 'Vertices', link: '/core/vertices' },
          { text: 'Edges', link: '/core/edges' },
          { text: 'Attributes', link: '/core/attributes' },
          { text: 'Neighbors & Degree', link: '/core/neighbors' },
        ]
      },
      {
        text: 'Traversals',
        collapsed: false,
        items: [
          { text: 'Walks', link: '/traversals/walk' },
          { text: 'Trails', link: '/traversals/trail' },
          { text: 'Paths', link: '/traversals/path' },
          { text: 'Circuits', link: '/traversals/circuit' },
          { text: 'Cycles', link: '/traversals/cycle' },
          { text: 'Building Walks Manually', link: '/traversals/building-walks' },
        ]
      },
      {
        text: 'Algorithms',
        collapsed: false,
        items: [
          { text: 'Choosing an Algorithm', link: '/algorithms/choosing' },
          { text: 'Finding Walks & Cycles', link: '/algorithms/walk-finding' },
          { text: 'Shortest Paths', link: '/algorithms/shortest-path' },
          { text: 'Minimum Spanning Trees', link: '/algorithms/minimum-spanning-trees' },
          { text: 'Topological Sorting', link: '/algorithms/topological-sorting' },
        ]
      },
      {
        text: 'Digging Deeper',
        collapsed: false,
        items: [
          { text: 'Performance', link: '/digging-deeper/performance' },
          { text: 'Serialization & Caching', link: '/digging-deeper/serialization' },
          { text: 'Error Handling', link: '/digging-deeper/error-handling' },
        ]
      }
    ],

    // Social Links
    socialLinks: [
      { icon: 'github', link: 'https://github.com/graphita/graphita' }
    ],

    // Enables an instant, local search bar
    search: {
      provider: 'local'
    },

    editLink: {
      pattern: 'https://github.com/graphita/graphita/edit/main/docs/:path',
      text: 'Edit this page on GitHub'
    },

    // Footer Configuration (Only shows on the home page usually)
    footer: {
      message: 'Released under the MIT License.',
      copyright: 'Copyright © 2026-present Graphita'
    }
  }
})
